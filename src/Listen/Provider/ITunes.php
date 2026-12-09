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
 * Search tracks with the iTunes Search API
 *
 * @see https://performance-partners.apple.com/search-api
 */
final readonly class ITunes
{
	private const API = 'https://itunes.apple.com/search';

	private const SEARCH_LIMIT = 10;

	private const EXPLICIT = 'explicit';

	/**
	 * The size of the artwork is part of its URL, the API only returns small sizes
	 */
	private const ARTWORK_SIZE_RETURNED  = '/100x100bb.';
	private const ARTWORK_SIZE_REQUESTED = '/600x600bb.';

	public function __construct(
		private JsonClient $client,
		private TrackMatcher $matcher,
	) {}

	/**
	 * @throws ServiceUnavailableException
	 */
	public function search(TrackMetadata $listened): ?ResolvedTrack
	{
		$result = $this->client->get(self::API . '?' . http_build_query(['term' => $listened->artist . ' ' . $listened->title, 'entity' => 'song', 'limit' => self::SEARCH_LIMIT])) ?? [];

		$candidates = array_filter($result['results'] ?? [], fn ($track): bool => is_array($track) && isset($track['trackId'], $track['trackName'], $track['artistName']));

		foreach ([true, false] as $strict) {
			foreach ($candidates as $track) {
				$length = isset($track['trackTimeMillis']) ? (int) $track['trackTimeMillis'] : null;
				if ($this->matcher->matches($listened, (string) $track['artistName'], (string) $track['trackName'], $length, $strict)) {
					return $this->createTrack($track);
				}
			}
		}

		return null;
	}

	private function createTrack(array $track): ResolvedTrack
	{
		$url     = is_string($track['trackViewUrl'] ?? null) ? $track['trackViewUrl'] : '';
		$artwork = is_string($track['artworkUrl100'] ?? null) ? str_replace(self::ARTWORK_SIZE_RETURNED, self::ARTWORK_SIZE_REQUESTED, $track['artworkUrl100']) : null;
		$genre   = is_string($track['primaryGenreName'] ?? null) && ($track['primaryGenreName'] !== '') ? [$track['primaryGenreName']] : [];

		return new ResolvedTrack(
			source: TrackSource::ITunes,
			sourceId: (string) $track['trackId'],
			artist: (string) $track['artistName'],
			title: (string) $track['trackName'],
			album: is_string($track['collectionName'] ?? null) ? $track['collectionName'] : null,
			length: isset($track['trackTimeMillis']) ? (int) $track['trackTimeMillis'] : null,
			url: $url,
			albumImage: $artwork,
			releaseDate: is_string($track['releaseDate'] ?? null) ? substr($track['releaseDate'], 0, 10) : null,
			explicit: isset($track['trackExplicitness']) ? ($track['trackExplicitness'] === self::EXPLICIT) : null,
			genres: $genre,
			links: ($url !== '') ? [$url] : [],
		);
	}
}
