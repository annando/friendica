<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\ListenBrainz;

use DateTimeImmutable;
use DateTimeZone;
use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\BaseModule;
use Friendica\Core\L10n;
use Friendica\Listen\CoverArt;
use Friendica\Listen\ScrobbleToken;
use Friendica\Model\User;
use Friendica\Module\Response;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Base class for the endpoints of the ListenBrainz API, so that scrobbler clients can submit and show the listens of a user
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/core.html
 */
abstract class BaseListenBrainz extends BaseModule
{
	public function __construct(
		protected readonly ScrobbleToken $scrobbleToken,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * Token from the "Authorization: Token <token>" header
	 */
	protected function getToken(): string
	{
		// workaround for HTTP-auth in CGI mode
		$authorization = (string) (($this->server['HTTP_AUTHORIZATION'] ?? '') ?: ($this->server['REDIRECT_REMOTE_USER'] ?? ''));
		if (!preg_match('/^Token\s+(\S+)$/i', trim($authorization), $matches)) {
			return '';
		}

		return $matches[1];
	}

	/**
	 * @return array Owner-view record of the user of the token, empty if the token or the user isn't valid
	 */
	protected function getOwner(string $token): array
	{
		$uid = $this->scrobbleToken->getUserId($token);
		if ($uid === 0) {
			$this->logger->info('Invalid scrobble token', ['agent' => $this->server['HTTP_USER_AGENT'] ?? '']);
			return [];
		}

		$owner = User::getOwnerDataById($uid);
		if (!$this->isActive($owner)) {
			$this->logger->info('Scrobble token of an inactive user', ['uid' => $uid]);
			return [];
		}

		return $owner;
	}

	/**
	 * Owner-view record of the user in the path, the listens of users are public at ListenBrainz
	 */
	protected function getUser(): array
	{
		$nickname = (string) ($this->parameters['nickname'] ?? '');

		$owner = User::getOwnerDataByNick($nickname);
		if (!$this->isActive($owner)) {
			$this->error(404, $this->t('Cannot find user: %s', $nickname));
		}

		return $owner;
	}

	/**
	 * Track in the format of the "track_metadata" of ListenBrainz
	 *
	 * @param array{artist: string, title: string, album: ?string, length: ?int, musicbrainz-id: ?string, hash: string, album-image: ?string} $track
	 */
	protected function getTrackMetadata(array $track): array
	{
		$metadata = [
			'artist_name'     => $track['artist'],
			'track_name'      => $track['title'],
			'release_name'    => $track['album'] ?: null,
			'additional_info' => array_filter([
				'duration_ms'    => $track['length'],
				'recording_mbid' => $track['musicbrainz-id'],
				'recording_msid' => $this->getRecordingMsid($track['hash']),
			], fn ($value): bool => $value !== null),
		];

		$mapping = array_filter(['recording_mbid' => $track['musicbrainz-id']]) + $this->getCoverIds($track['album-image']);
		if (!empty($mapping)) {
			$metadata['mbid_mapping'] = $mapping;
		}

		return $metadata;
	}

	/**
	 * Ids of the album cover at the Cover Art Archive
	 *
	 * ListenBrainz doesn't return links to the covers, the clients create them from these ids.
	 * Some use the "release_mbid", so it has to be the release that contains the cover.
	 *
	 * @param ?string $albumImage Link to the album cover
	 * @return array{caa_id?: int, caa_release_mbid?: string, release_mbid?: string} Empty when the cover isn't from the Cover Art Archive
	 */
	protected function getCoverIds(?string $albumImage): array
	{
		$cover = CoverArt::fromUrl($albumImage);
		if ($cover === null) {
			return [];
		}

		return ['caa_id' => $cover->id, 'caa_release_mbid' => $cover->releaseMbid, 'release_mbid' => $cover->releaseMbid];
	}

	/**
	 * Id of the track in the format of the MessyBrainz id that ListenBrainz assigns to submitted tracks
	 *
	 * Clients need it, Pano Scrobbler for example only updates its notification of the playing track when it gets one.
	 *
	 * @param string $hash Hash of the track, see TrackMetadata::hash()
	 */
	protected function getRecordingMsid(string $hash): string
	{
		return vsprintf('%s-%s-5%s-%s%s-%s', [
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			substr($hash, 13, 3),
			dechex(8 | (hexdec($hash[16]) & 3)),
			substr($hash, 17, 3),
			substr($hash, 20, 12),
		]);
	}

	/**
	 * @param string $date Date in UTC like it is stored in the database
	 */
	protected function getTimestamp(string $date): int
	{
		return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->getTimestamp();
	}

	/**
	 * Error in the format of ListenBrainz
	 */
	protected function error(int $code, string $message): never
	{
		$this->earlyJsonError($code, ['code' => $code, 'error' => $message]);
	}

	/**
	 * @param array|false $owner Owner-view record
	 */
	private function isActive(array|false $owner): bool
	{
		return !empty($owner) && !$owner['blocked'] && !$owner['account_removed'] && !$owner['account_expired'] && $owner['verified'];
	}
}
