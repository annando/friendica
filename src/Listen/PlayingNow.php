<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Enum\Duration;

/**
 * The track a user is currently listening to, it is kept in the cache until the track should have ended
 */
final readonly class PlayingNow
{
	/** Used when the length of the track is unknown */
	private const DEFAULT_DURATION = 10 * Duration::MINUTE;

	public function __construct(private ICanCache $cache) {}

	public function set(int $uid, TrackMetadata $track): void
	{
		$duration = $track->length !== null ? (int) ceil($track->length / 1000) : self::DEFAULT_DURATION;

		$this->cache->set($this->getKey($uid), [
			'artist'         => $track->artist,
			'title'          => $track->title,
			'album'          => $track->album,
			'length'         => $track->length,
			'musicbrainz-id' => $track->musicbrainzId,
			'hash'           => $track->hash(),
		], $duration);
	}

	/**
	 * @return array{artist: string, title: string, album: ?string, length: ?int, musicbrainz-id: ?string, hash: string}|null
	 */
	public function get(int $uid): ?array
	{
		$track = $this->cache->get($this->getKey($uid));

		return is_array($track) && isset($track['hash']) ? $track : null;
	}

	private function getKey(int $uid): string
	{
		return 'listen:playing-now:' . $uid;
	}
}
