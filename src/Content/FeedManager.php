<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content;

use Friendica\Content\Contact\Repository\ContactByType;
use Friendica\Content\Contact\Repository\OwnerThreads;
use Friendica\Content\Contact\Service\OwnerThreadSeen;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\Plaintext;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\L10n;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Util\Network;
use Friendica\Util\Proxy;
use Friendica\Util\Strings;

/**
 * This class handles methods related to the subscribed RSS/Atom feeds
 */
class FeedManager
{
	private const CACHE_KEY = 'FeedManager::countNewPosts:';

	/** @var array[] Feeds per user, so that they are only fetched once per request */
	private array $feeds = [];

	public function __construct(
		private readonly ContactByType $contacts,
		private readonly OwnerThreads $threads,
		private readonly OwnerThreadSeen $seen,
		private readonly Database $database,
		private readonly L10n $l10n,
		private readonly ICanCache $cache,
		private readonly PostMediaRepository $postMedia,
	) {}

	/**
	 * Fetches the feeds that the user is subscribed to. Feeds that publish videos are shown as video channels instead.
	 *
	 * @param int $uid User id
	 *
	 * @return array{url: string, addr: string, alias: string, name: string, id: int, pid: int, micro: ?string, thumb: ?string, updated: string, network: string, about: string, gsid: ?int}[]
	 * @throws \Exception
	 */
	public function getList(int $uid): array
	{
		$this->feeds[$uid] ??= $this->contacts->selectFeedsForUser($uid, false);

		return $this->feeds[$uid];
	}

	/**
	 * Fetches a single feed that the user is subscribed to
	 *
	 * @param int $uid  User id
	 * @param int $pcid Public contact id of the feed
	 *
	 * @return array Feed in the format of getList(), empty if the user isn't subscribed to it
	 * @throws \Exception
	 */
	public function getFeed(int $uid, int $pcid): array
	{
		return array_column($this->getList($uid), null, 'pid')[$pcid] ?? [];
	}

	/**
	 * Fetches the feeds of the user, optionally only the ones on a single server
	 *
	 * @param int    $uid  User id
	 * @param string $host Host name of the server, all feeds if it is empty
	 *
	 * @return array
	 * @throws \Exception
	 */
	public function getListByHost(int $uid, string $host = ''): array
	{
		$contacts = $this->getList($uid);
		if ($host === '') {
			return $contacts;
		}

		return array_values(array_filter($contacts, fn (array $contact): bool => strcasecmp(parse_url((string) $contact['url'], PHP_URL_HOST) ?: '', $host) === 0));
	}

	/**
	 * Fetches the number of posts and the number of new posts per feed
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 *
	 * @return array Statistics keyed by the public contact id
	 * @throws \Exception
	 */
	public function getFeedStats(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		$stats = [];

		foreach ($this->threads->countThreads($uid, $pcids) as $pcid => $count) {
			$stats[$pcid] = [
				'posts' => $count['threads'],
				'new'   => 0,
			];
		}

		foreach ($this->threads->countUnreadThreads($uid, $pcids, [Item::GRAVITY_PARENT]) as $pcid => $new) {
			if (isset($stats[$pcid])) {
				$stats[$pcid]['new'] = $new;
			}
		}

		return $stats;
	}

	/**
	 * Counts the new posts in all feeds of the user
	 *
	 * This is meant for the navigation bar, so the number is cached for a short time.
	 *
	 * @param int $uid User id
	 *
	 * @return int
	 * @throws \Exception
	 */
	public function countNewPosts(int $uid): int
	{
		$count = $this->cache->get(self::CACHE_KEY . $uid);
		if (is_int($count)) {
			return $count;
		}

		$pcids = array_column($this->getList($uid), 'pid');
		$count = empty($pcids) ? 0 : array_sum($this->threads->countUnreadThreads($uid, $pcids, [Item::GRAVITY_PARENT]));

		$this->cache->set(self::CACHE_KEY . $uid, $count, Duration::MINUTE);

		return $count;
	}

	/**
	 * Invalidates the cache of countNewPosts() for the user
	 *
	 * @param int $uid User id
	 */
	public function invalidateNewCache(int $uid): void
	{
		$this->cache->delete(self::CACHE_KEY . $uid);
	}

	/**
	 * Marks all posts of a feed as seen
	 *
	 * @param int $uid  User id
	 * @param int $pcid Public contact id of the feed
	 * @throws \Exception
	 */
	public function markSeen(int $uid, int $pcid): void
	{
		$this->seen->markSeen($uid, [$pcid]);
		$this->invalidateNewCache($uid);
	}

	/**
	 * Marks a single post of one of the feeds of the user as seen
	 *
	 * @param int $uid   User id
	 * @param int $uriId Uri-id of the post
	 * @throws \Exception
	 */
	public function markPostSeen(int $uid, int $uriId): void
	{
		$this->seen->markThreadSeen($uid, array_column($this->getList($uid), 'pid'), $uriId);
		$this->invalidateNewCache($uid);
	}

	/**
	 * Marks all posts of all feeds of the user as seen
	 *
	 * @param int    $uid  User id
	 * @param string $host Limits the feeds to the ones on this server, if it isn't empty
	 * @throws \Exception
	 */
	public function markAllSeen(int $uid, string $host = ''): void
	{
		$this->seen->markSeen($uid, array_column($this->getListByHost($uid, $host), 'pid'));
		$this->invalidateNewCache($uid);
	}

	/**
	 * Fetches the newest posts of the given feeds, ordered by the date of the entries in the feeds
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 * @param int   $start Offset
	 * @param int   $limit Number of posts
	 *
	 * @return int[] Uri-ids of the posts
	 * @throws \Exception
	 */
	public function getPostIds(int $uid, array $pcids, int $start, int $limit): array
	{
		return $this->threads->getThreadIdsByCreation($uid, $pcids, $start, $limit);
	}

	/**
	 * Fetches the newest unseen posts of the given feeds, ordered by the date of the entries in the feeds
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 * @param int   $limit Number of posts
	 *
	 * @return int[] Uri-ids of the posts
	 * @throws \Exception
	 */
	public function getUnseenPostIds(int $uid, array $pcids, int $limit): array
	{
		return $this->threads->getUnseenThreadIdsByCreation($uid, $pcids, $limit);
	}

	/**
	 * Fetches the newest post of every given feed
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 *
	 * @return int[] Uri-id of the newest post, keyed by the public contact id. Feeds without posts are missing.
	 * @throws \Exception
	 */
	public function getLatestPostIds(int $uid, array $pcids): array
	{
		$latest = [];
		foreach ($pcids as $pcid) {
			$postIds = $this->getPostIds($uid, [$pcid], 0, 1);
			if (!empty($postIds)) {
				$latest[$pcid] = $postIds[0];
			}
		}

		return $latest;
	}

	/**
	 * Prepares the given posts for the display with a picture, a title and a teaser
	 *
	 * @param int   $uid    User id
	 * @param int[] $uriIds Uri-ids of the posts in the order of the display
	 *
	 * @return array Posts keyed by the uri-id
	 * @throws \Exception
	 */
	public function getPosts(int $uid, array $uriIds): array
	{
		if (empty($uriIds)) {
			return [];
		}

		$posts  = [];
		$fields = ['uri-id', 'guid', 'title', 'body', 'plink', 'post-type', 'created', 'owner-id', 'owner-updated'];
		$rows   = Post::selectForUser($uid, $fields, DBA::mergeConditions(["(`uid` = 0 OR (`uid` = ? AND NOT `global`))", $uid], ['uri-id' => $uriIds]));
		while ($post = Post::fetch($rows)) {
			$posts[$post['uri-id']] ??= $post;
		}
		$this->database->close($rows);

		$unseen = $this->threads->getUnseen($uid, $uriIds);

		$result = [];
		foreach ($uriIds as $uriId) {
			if (empty($posts[$uriId])) {
				continue;
			}

			$post = $posts[$uriId];

			$result[$uriId] = array_merge($this->getTeaser($post, $uid), [
				'uri_id'    => $uriId,
				'display'   => 'display/' . $post['guid'],
				'received'  => $this->l10n->relativeTime($post['created']),
				'date'      => $this->l10n->fullDateTime($post['created']),
				'timestamp' => $post['created'],
				'unseen'    => in_array($uriId, $unseen),
			]);
		}

		return $result;
	}

	/**
	 * Collects picture, title, teaser text and the audio of a post
	 *
	 * Posts with fetched page information carry them in the attached link. Otherwise they are taken
	 * from the title, the body and the first attached picture of the post.
	 *
	 * @param array $post Post with the fields uri-id, guid, title, body, plink, post-type, owner-id and owner-updated
	 * @param int   $uid  User id
	 *
	 * @return array{link: string, external: bool, title: string, text: string, image: string, author: string, media: string, player: string, duration: string, play: string}
	 * @throws \Exception
	 */
	private function getTeaser(array $post, int $uid): array
	{
		$teaser = [
			'link'     => Network::isValidHttpUrl((string) $post['plink']) ? (string) $post['plink'] : '',
			'external' => true,
			'title'    => '',
			'text'     => '',
			'image'    => '',
			'author'   => '',
			'media'    => '',
			'player'   => '',
			'duration' => '',
			'play'     => '',
		];

		foreach ($this->postMedia->selectByUriId($post['uri-id'], [PostMedia::TYPE_HTML, PostMedia::TYPE_IMAGE, PostMedia::TYPE_AUDIO, PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS]) as $media) {
			if ($media->isPlayable()) {
				// Podcasts carry the episode as an audio or video attachment, its preview is the cover of the episode.
				// The episode is played in the popup player that is opened with the picture.
				if ($teaser['media'] === '' && $uid) {
					$teaser = $this->setPlayer($teaser, $media);
					if ($teaser['image'] === '' && isset($media->preview)) {
						$teaser['image'] = Post\Media::getPreviewUrlForId($media->id, (string) $media->url, Proxy::SIZE_SMALL);
					}
				}
			} elseif ($media->type === PostMedia::TYPE_HTML) {
				if ($teaser['title'] !== '') {
					continue;
				}

				// Videos from video platforms (e.g. YouTube) are played in the embedded player of the page
				if ($teaser['media'] === '' && $uid && ((int) $post['post-type'] === Item::PT_DOCUMENT) && $media->isEmbeddable() && $this->postMedia->mayEmbedMedia($uid, $media)) {
					$teaser = $this->setPlayer($teaser, $media);
				}

				$teaser['link']   = $teaser['link'] ?: (string) $media->url;
				$teaser['title']  = $this->toText((string) $media->name);
				$teaser['text']   = $this->toText((string) $media->description);
				$teaser['author'] = $this->getAuthor($media);
				if (isset($media->preview)) {
					$teaser['image'] = Post\Media::getPreviewUrlForId($media->id, (string) $media->url, Proxy::SIZE_SMALL);
				}
			} elseif ($teaser['image'] === '' && !$this->isTooSmall($media)) {
				$teaser['image'] = Post\Media::getUrlForId($media->id, (string) $media->url, Proxy::SIZE_SMALL);
			}
		}

		if ($teaser['link'] === '') {
			$teaser['link']     = 'display/' . $post['guid'];
			$teaser['external'] = false;
		}

		// Podcast episodes without a cover are shown with the picture of the feed
		if ($teaser['media'] !== '' && $teaser['image'] === '') {
			$teaser['image'] = Contact::getAvatarUrlForId($post['owner-id'], Proxy::SIZE_SMALL, $post['owner-updated'] ?? '');
		}

		// The link to the original entry is appended as a separate line, it isn't part of the teaser
		$body = preg_replace('/\[hr\]|\[url\][^\[]*\[\/url\]/i', '', BBCode::removeAttachment($post['body']));
		$body = trim(BBCode::toPlaintext($body, false));

		if ($teaser['title'] === '') {
			$teaser['title'] = $this->toText((string) $post['title']);
		}

		// Posts without a title are notes, their first line is used as the title
		if ($teaser['title'] === '') {
			$lines           = preg_split('/\R+/', $body, 2);
			$teaser['title'] = trim($lines[0]);
			$body            = trim($lines[1] ?? '');
		}

		if ($teaser['text'] === '' || $teaser['text'] === $teaser['title']) {
			$teaser['text'] = str_starts_with($body, $teaser['title']) ? trim(mb_substr($body, mb_strlen($teaser['title']))) : $body;
		}

		$teaser['title'] = Plaintext::shorten($teaser['title'], 150);
		$teaser['text']  = Plaintext::shorten(preg_replace('/\s+/', ' ', $teaser['text']), 300);

		return $teaser;
	}

	/**
	 * Lets the picture of the post open the popup player for the media
	 *
	 * @param array     $teaser
	 * @param PostMedia $media
	 *
	 * @return array
	 * @throws \Exception
	 */
	private function setPlayer(array $teaser, PostMedia $media): array
	{
		// The duration isn't part of the media entity
		$duration = (int) ($this->database->selectFirst('post-media', ['duration'], ['id' => $media->id])['duration'] ?? 0);

		return array_merge($teaser, [
			'media'    => (string) $media->url,
			'player'   => 'media/player/' . $media->id,
			'duration' => $this->formatDuration($duration),
			'play'     => $this->l10n->t('Play'),
		]);
	}

	/**
	 * Formats the duration of an audio as "H:MM:SS" or "M:SS"
	 *
	 * @param int $seconds Duration in seconds
	 *
	 * @return string Formatted duration or an empty string when it is unknown
	 */
	private function formatDuration(int $seconds): string
	{
		if ($seconds <= 0) {
			return '';
		}

		if ($seconds >= 3600) {
			return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
		}

		return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
	}

	/**
	 * Tracking pixels and icons aren't suited as a preview picture
	 *
	 * @param PostMedia $media
	 *
	 * @return bool
	 */
	private function isTooSmall(PostMedia $media): bool
	{
		return (!empty($media->width) && $media->width < 100) || (!empty($media->height) && $media->height < 100);
	}

	/**
	 * The metadata of attached links is provided by remote systems and may contain HTML
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	private function toText(string $text): string
	{
		return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	/**
	 * Author and publisher of an attached link like in the link preview of a post
	 *
	 * @param PostMedia $media
	 *
	 * @return string
	 */
	private function getAuthor(PostMedia $media): string
	{
		if (empty($media->publisherName)) {
			return (string) $media->authorName;
		}

		if (empty($media->authorName)) {
			return $media->publisherName;
		}

		return $media->authorName . ' (' . $media->publisherName . ')';
	}

	/**
	 * Prepares the header of a feed (name, avatar, statistics and description) for the display
	 *
	 * @param array $feed  Feed from getList()
	 * @param array $stats Statistics of the feed from getFeedStats()
	 *
	 * @return array
	 */
	public function getHeader(array $feed, array $stats): array
	{
		return [
			'title'         => $feed['name'],
			'profile'       => Contact::magicLinkByContact($feed),
			'thumb'         => Contact::getThumb($feed),
			'about'         => nl2br(Strings::escapeHtml(BBCode::toPlaintext($feed['about'], false))),
			'readonly'      => false,
			'threads_label' => $this->l10n->t('Posts'),
			'threads_count' => $stats['posts'],
			'unread_label'  => $this->l10n->t('New'),
			'unread_count'  => $stats['new'],
		];
	}

	/**
	 * Creates the link to the page of a feed
	 *
	 * @param array $contact Feed with the public contact id in the pid field
	 *
	 * @return string
	 */
	public function getLink(array $contact): string
	{
		return 'feeds/feed/' . $contact['pid'];
	}
}
