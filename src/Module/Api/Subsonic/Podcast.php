<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\Content\Contact\Repository\ContactByType;
use Friendica\Content\Contact\Repository\OwnerThreads;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\PodcastBookmarks;
use Friendica\Content\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Content\Text\BBCode;
use Friendica\Model\Contact;
use Friendica\Model\Post;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Proxy;

/**
 * Creates the podcast channels and episodes of the Subsonic API from the audio feeds that the user is subscribed to
 *
 * Channels have got the id "pc-<public contact id>", episodes "ep-<uri-id>". The episode id is used for streaming as well.
 * The play count is 1 when the episode has been seen, which happens when it is played or opened in the web interface.
 *
 * @see https://opensubsonic.github.io/docs/responses/podcastchannel/
 * @see https://opensubsonic.github.io/docs/responses/podcastepisode/
 */
final class Podcast
{
	public const CHANNEL_PREFIX = 'pc-';
	public const EPISODE_PREFIX = 'ep-';

	// Number of episodes per channel in the channel list
	public const EPISODES_PER_CHANNEL = 50;

	private const SUFFIXES = [
		'audio/mpeg'  => 'mp3',
		'audio/mp3'   => 'mp3',
		'audio/mp4'   => 'm4a',
		'audio/x-m4a' => 'm4a',
		'audio/aac'   => 'aac',
		'audio/ogg'   => 'ogg',
		'audio/opus'  => 'opus',
		'audio/flac'  => 'flac',
	];

	/** @var array[] Audio feeds per user, keyed by the public contact id */
	private array $feeds = [];

	public function __construct(
		private readonly ContactByType $contacts,
		private readonly OwnerThreads $threads,
		private readonly PostMediaRepository $postMedia,
		private readonly PodcastBookmarks $bookmarks,
	) {}

	/**
	 * @param int      $uid          User id
	 * @param int|null $pcid         Public contact id of a single channel, all channels when it is null
	 * @param bool     $withEpisodes Include the newest episodes of every channel
	 *
	 * @return array[]
	 * @throws \Exception
	 */
	public function getChannels(int $uid, ?int $pcid, bool $withEpisodes): array
	{
		$feeds = $this->getFeeds($uid);
		if ($pcid !== null) {
			$feeds = isset($feeds[$pcid]) ? [$pcid => $feeds[$pcid]] : [];
		}

		$channels = [];
		foreach ($feeds as $feed) {
			$channel = [
				'id'          => self::CHANNEL_PREFIX . $feed['pid'],
				'url'         => $feed['url'],
				'title'       => $feed['name'],
				'description' => trim(BBCode::toPlaintext((string) $feed['about'], false)),
				'coverArt'    => self::CHANNEL_PREFIX . $feed['pid'],
				'status'      => 'completed',
			];

			if ($withEpisodes) {
				$episodes = $this->createEpisodes($uid, $this->threads->getThreadIdsByCreation($uid, [$feed['pid']], 0, self::EPISODES_PER_CHANNEL));
				if (!empty($episodes)) {
					$channel['episode'] = $episodes;
				}
			}

			$channels[] = $channel;
		}

		return $channels;
	}

	/**
	 * @param int $uid   User id
	 * @param int $count Number of episodes
	 *
	 * @return array[] Newest episodes of all channels
	 * @throws \Exception
	 */
	public function getNewestEpisodes(int $uid, int $count): array
	{
		$feeds = $this->getFeeds($uid);
		if (empty($feeds)) {
			return [];
		}

		return $this->createEpisodes($uid, $this->threads->getThreadIdsByCreation($uid, array_keys($feeds), 0, $count));
	}

	/**
	 * @param int $uid   User id
	 * @param int $uriId Uri-id of the episode
	 *
	 * @return array|null Episode, null when it doesn't exist or isn't part of a channel of the user
	 * @throws \Exception
	 */
	public function getEpisode(int $uid, int $uriId): ?array
	{
		return $this->createEpisodes($uid, [$uriId])[0] ?? null;
	}

	/**
	 * @param int    $uid      User id
	 * @param string $username Nickname of the user
	 *
	 * @return array[] Bookmarks with their episodes, the newest first. Bookmarks of episodes that don't exist anymore are left out.
	 * @throws \Exception
	 */
	public function getBookmarks(int $uid, string $username): array
	{
		$bookmarks = $this->bookmarks->get($uid);
		$episodes  = array_column($this->createEpisodes($uid, array_keys($bookmarks)), null, 'id');

		$result = [];
		foreach ($bookmarks as $uriId => $bookmark) {
			if (!isset($episodes[self::EPISODE_PREFIX . $uriId])) {
				continue;
			}

			$result[] = [
				'position' => $bookmark['position'],
				'username' => $username,
				'comment'  => $bookmark['comment'],
				'created'  => $bookmark['created'],
				'changed'  => $bookmark['changed'],
				'entry'    => $episodes[self::EPISODE_PREFIX . $uriId],
			];
		}

		return $result;
	}

	/**
	 * @param int $uid User id
	 *
	 * @return int[] Ids of the user contacts of the channels, keyed by the public contact id
	 * @throws \Exception
	 */
	public function getChannelContactIds(int $uid): array
	{
		return array_map(fn (array $feed): int => (int) $feed['id'], $this->getFeeds($uid));
	}

	/**
	 * @param int $uid   User id
	 * @param int $uriId Uri-id of the episode
	 *
	 * @return string URL of the audio file, empty when the episode isn't part of a channel of the user
	 * @throws \Exception
	 */
	public function getAudioUrl(int $uid, int $uriId): string
	{
		$media = $this->getEpisodeData($uid, [$uriId])[$uriId]['media'] ?? null;

		return $media ? (string) $media->url : '';
	}

	/**
	 * @param int    $uid  User id
	 * @param string $id   Id of a channel or an episode
	 * @param string $size One of the Proxy::SIZE_* constants
	 *
	 * @return string URL of the picture, empty when there is none
	 * @throws \Exception
	 */
	public function getCoverUrl(int $uid, string $id, string $size): string
	{
		$feeds = $this->getFeeds($uid);

		$pcid = self::parseId($id, self::CHANNEL_PREFIX);
		if ($pcid !== null) {
			return isset($feeds[$pcid]) ? Contact::getAvatarUrlForId($feeds[$pcid]['id'], $size, $feeds[$pcid]['updated']) : '';
		}

		$uriId = self::parseId($id, self::EPISODE_PREFIX);
		if ($uriId === null) {
			return '';
		}

		$episode = $this->getEpisodeData($uid, [$uriId])[$uriId] ?? null;
		if (empty($episode)) {
			return '';
		}

		if (isset($episode['media']->preview)) {
			return Post\Media::getPreviewUrlForId($episode['media']->id, (string) $episode['media']->url, $size);
		}

		$feed = $feeds[$episode['post']['owner-id']];
		return Contact::getAvatarUrlForId($feed['id'], $size, $feed['updated']);
	}

	/**
	 * Picks the size of the proxy that fits the requested size in pixels
	 *
	 * @param int $pixels Requested size, 0 for the original size
	 *
	 * @return string One of the Proxy::SIZE_* constants
	 */
	public static function getProxySize(int $pixels): string
	{
		if ($pixels <= 0) {
			return Proxy::SIZE_LARGE;
		}

		foreach ([Proxy::SIZE_MICRO, Proxy::SIZE_THUMB, Proxy::SIZE_SMALL, Proxy::SIZE_MEDIUM] as $size) {
			if ($pixels <= Proxy::getPixelsFromSize($size)) {
				return $size;
			}
		}

		return Proxy::SIZE_LARGE;
	}

	/**
	 * @param string $id     Id from the request
	 * @param string $prefix CHANNEL_PREFIX or EPISODE_PREFIX
	 *
	 * @return int|null Numeric part of the id, null if the id has got a different prefix
	 */
	public static function parseId(string $id, string $prefix): ?int
	{
		if (!str_starts_with($id, $prefix) || !ctype_digit(substr($id, strlen($prefix)))) {
			return null;
		}

		return (int) substr($id, strlen($prefix));
	}

	/**
	 * @param PostMedia $media Audio file of the episode
	 *
	 * @return string File extension
	 */
	public static function getSuffix(PostMedia $media): string
	{
		$extension = strtolower(pathinfo((string) parse_url((string) $media->url, PHP_URL_PATH), PATHINFO_EXTENSION));
		if (preg_match('/^[a-z0-9]{2,5}$/', $extension)) {
			return $extension;
		}

		$mimetype = $media->mimetype->type . '/' . $media->mimetype->subtype;

		return self::SUFFIXES[$mimetype] ?? $media->mimetype->subtype;
	}

	/**
	 * @return array[] Audio feeds of the user, keyed by the public contact id
	 * @throws \Exception
	 */
	private function getFeeds(int $uid): array
	{
		return $this->feeds[$uid] ??= array_column($this->contacts->selectAudioFeedsForUser($uid), null, 'pid');
	}

	/**
	 * Fetches the posts and their audio files. Posts without audio and posts that aren't part of a channel are left out.
	 *
	 * @param int   $uid    User id
	 * @param int[] $uriIds Uri-ids of the episodes
	 *
	 * @return array<int, array{post: array, media: PostMedia}> Keyed by the uri-id
	 * @throws \Exception
	 */
	private function getEpisodeData(int $uid, array $uriIds): array
	{
		$feeds = $this->getFeeds($uid);
		$posts = $this->threads->getPosts($uid, $uriIds, ['title', 'body', 'created', 'owner-id']);
		if (empty($feeds) || empty($posts)) {
			return [];
		}

		$episodes = [];
		foreach ($this->postMedia->selectByUriIds(array_keys($posts), [PostMedia::TYPE_AUDIO]) as $uriId => $media) {
			if (!isset($feeds[$posts[$uriId]['owner-id']])) {
				continue;
			}

			$episodes[$uriId] = ['post' => $posts[$uriId], 'media' => reset($media)];
		}

		return $episodes;
	}

	/**
	 * @param int   $uid    User id
	 * @param int[] $uriIds Uri-ids of the episodes in the order of the result
	 *
	 * @return array[]
	 * @throws \Exception
	 */
	private function createEpisodes(int $uid, array $uriIds): array
	{
		$feeds     = $this->getFeeds($uid);
		$data      = $this->getEpisodeData($uid, $uriIds);
		$durations = $this->postMedia->selectDurations(array_map(fn (array $episode): int => $episode['media']->id, $data));
		$bookmarks = $this->bookmarks->get($uid);
		$unseen    = $this->threads->getUnseen($uid, array_keys($data));

		$episodes = [];
		foreach ($uriIds as $uriId) {
			if (!isset($data[$uriId])) {
				continue;
			}

			$post    = $data[$uriId]['post'];
			$media   = $data[$uriId]['media'];
			$feed    = $feeds[$post['owner-id']];
			$body    = preg_replace('/\[hr\]|\[url\][^\[]*\[\/url\]/i', '', BBCode::removeAttachment((string) $post['body']));
			$text    = trim(BBCode::toPlaintext($body, false));
			$title   = trim((string) $post['title']) ?: trim(preg_split('/\R/', $text, 2)[0]);
			$created = DateTimeFormat::utc($post['created'], DateTimeFormat::ATOM);

			$episodes[] = array_filter([
				'id'               => self::EPISODE_PREFIX . $uriId,
				'streamId'         => self::EPISODE_PREFIX . $uriId,
				'channelId'        => self::CHANNEL_PREFIX . $feed['pid'],
				'parent'           => self::CHANNEL_PREFIX . $feed['pid'],
				'isDir'            => false,
				'title'            => $title,
				'album'            => $feed['name'],
				'artist'           => $feed['name'],
				'coverArt'         => self::EPISODE_PREFIX . $uriId,
				'size'             => $media->size,
				'contentType'      => $media->mimetype->type . '/' . $media->mimetype->subtype,
				'suffix'           => self::getSuffix($media),
				'duration'         => $durations[$media->id] ?? null,
				'description'      => $text,
				'status'           => 'completed',
				'publishDate'      => $created,
				'created'          => $created,
				'type'             => 'podcast',
				'isVideo'          => false,
				'bookmarkPosition' => $bookmarks[$uriId]['position'] ?? null,
				'playCount'        => in_array($uriId, $unseen) ? 0 : 1,
			], fn ($value): bool => $value !== null);
		}

		return $episodes;
	}
}
