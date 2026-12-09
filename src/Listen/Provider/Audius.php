<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Provider;

use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Exception\ServiceUnavailableException;
use Friendica\Listen\ResolvedTrack;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;

/**
 * Search tracks at Audius, a platform where artists upload their tracks
 *
 * @see https://docs.audius.co/api
 */
final readonly class Audius
{
	private const API = 'https://api.audius.co/v1/tracks/search';
	private const WEB = 'https://audius.co';

	/**
	 * The API requires the name of the requesting application
	 */
	private const APP_NAME = 'Friendica';

	private const ARTWORK_SIZE = '480x480';

	private const MILLISECONDS_PER_SECOND = 1000;

	public function __construct(
		private JsonClient $client,
		private TrackMatcher $matcher,
	) {}

	/**
	 * @throws ServiceUnavailableException
	 */
	public function search(TrackMetadata $listened): ?ResolvedTrack
	{
		$result = $this->client->get(self::API . '?' . http_build_query(['query' => $listened->artist . ' ' . $listened->title, 'app_name' => self::APP_NAME])) ?? [];

		$candidates = array_filter($result['data'] ?? [], fn ($track): bool => is_array($track) && isset($track['id'], $track['title'], $track['permalink'], $track['user']['name']) && !($track['is_delete'] ?? false));

		foreach ([true, false] as $strict) {
			foreach ($candidates as $track) {
				$length = isset($track['duration']) ? (int) $track['duration'] * self::MILLISECONDS_PER_SECOND : null;
				if ($this->matcher->matches($listened, (string) $track['user']['name'], (string) $track['title'], $length, $strict)) {
					return $this->createTrack($track);
				}
			}
		}

		return null;
	}

	private function createTrack(array $track): ResolvedTrack
	{
		$url = self::WEB . $track['permalink'];

		return new ResolvedTrack(
			source: TrackSource::Audius,
			sourceId: (string) $track['id'],
			artist: (string) $track['user']['name'],
			title: $this->matcher->removeArtist((string) $track['user']['name'], (string) $track['title']),
			length: isset($track['duration']) ? (int) $track['duration'] * self::MILLISECONDS_PER_SECOND : null,
			isrc: is_string($track['isrc'] ?? null) && ($track['isrc'] !== '') ? $track['isrc'] : null,
			url: $url,
			albumImage: is_string($track['artwork'][self::ARTWORK_SIZE] ?? null) ? $track['artwork'][self::ARTWORK_SIZE] : null,
			releaseDate: is_string($track['release_date'] ?? null) ? substr($track['release_date'], 0, 10) : null,
			genres: is_string($track['genre'] ?? null) && ($track['genre'] !== '') ? [$track['genre']] : [],
			links: [$url],
		);
	}
}
