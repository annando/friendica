<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Protocol\ActivityPub;

use Friendica\App\BaseURL;
use Friendica\Core\Worker;
use Friendica\Listen\Scrobble;
use Friendica\Protocol\ActivityPub;
use Friendica\Util\DateTimeFormat;
use Psr\Log\LoggerInterface;

/**
 * Sends the listens of local users to their followers
 *
 * The track is embedded in the format of Funkwhale, so that its data is defined in an existing vocabulary.
 * Funkwhale itself only takes the id of the track and fetches it, which isn't supported yet.
 *
 * @see TrackSerializer in funkwhale_api/federation/serializers.py
 */
final readonly class ListenTransmitter
{
	public function __construct(
		private BaseURL $baseUrl,
		private LoggerInterface $logger,
	) {}

	/**
	 * @param array    $owner    Owner-view record of the listener
	 * @param string   $id       Id of the listen activity
	 * @param Scrobble $scrobble Listen
	 */
	public function createActivity(array $owner, string $id, Scrobble $scrobble): array
	{
		$track = [
			'type'          => 'Track',
			'id'            => $id . '#track',
			'name'          => $scrobble->track->title,
			'artist_credit' => [[
				'type'       => 'ArtistCredit',
				'artist'     => ['type' => 'Artist', 'name' => $scrobble->track->artist],
				'credit'     => $scrobble->track->artist,
				'joinphrase' => '',
				'index'      => 0,
			]],
		];

		if ($scrobble->track->album !== null) {
			$track['album'] = ['type' => 'Album', 'name' => $scrobble->track->album];
		}

		if ($scrobble->track->length !== null) {
			$track['duration'] = 'PT' . rtrim(rtrim(sprintf('%.3F', $scrobble->track->length / 1000), '0'), '.') . 'S';
		}

		if ($scrobble->track->musicbrainzId !== null) {
			$track['musicbrainzId'] = $scrobble->track->musicbrainzId;
		}

		return [
			'@context'  => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', 'https://funkwhale.audio/ns'],
			'id'        => $id,
			'type'      => 'Listen',
			'actor'     => $owner['url'],
			'published' => DateTimeFormat::utc('@' . $scrobble->listenedAt, DateTimeFormat::ATOM),
			'to'        => [ActivityPub::PUBLIC_COLLECTION],
			'cc'        => [$this->baseUrl . '/followers/' . $owner['nick']],
			'object'    => $track,
		];
	}

	/**
	 * Queues the delivery of the listen activity to the inboxes of the followers
	 */
	public function send(int $uid, array $activity): void
	{
		$inboxes = Transmitter::fetchTargetInboxesforUser($uid);

		foreach (array_keys($inboxes) as $inbox) {
			Worker::add(['priority' => Worker::PRIORITY_MEDIUM, 'dont_fork' => true], 'SendListen', $uid, $inbox, $activity);
		}

		$this->logger->info('Listen queued for delivery', ['id' => $activity['id'], 'uid' => $uid, 'inboxes' => count($inboxes)]);
	}
}
