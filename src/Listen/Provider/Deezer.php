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
 * Search tracks at Deezer
 *
 * @see https://developers.deezer.com/api
 */
final readonly class Deezer
{
	private const API = 'https://api.deezer.com';

	private const SEARCH_LIMIT = 10;

	/**
	 * Deezer reports errors with HTTP code 200, these error codes mean that the request should be repeated later
	 *
	 * @see https://developers.deezer.com/api/errors
	 */
	private const TEMPORARY_ERRORS = [4, 700];

	private const MILLISECONDS_PER_SECOND = 1000;

	public function __construct(
		private JsonClient $client,
		private TrackMatcher $matcher,
	) {}

	/**
	 * The search results are ordered by popularity, so the first matching result is the best known version of the track
	 *
	 * The search with "artist:" and "track:" fields misses new tracks, so the plain search is used.
	 *
	 * @throws ServiceUnavailableException
	 */
	public function search(TrackMetadata $listened): ?ResolvedTrack
	{
		$results = $this->request('/search?' . http_build_query(['q' => $listened->artist . ' ' . $listened->title, 'limit' => self::SEARCH_LIMIT]));
		if (!is_array($results['data'] ?? null)) {
			return null;
		}

		$candidates = array_filter($results['data'], fn ($result): bool => is_array($result) && isset($result['id'], $result['title'], $result['artist']['name']));

		foreach ([true, false] as $strict) {
			foreach ($candidates as $candidate) {
				$length = isset($candidate['duration']) ? (int) $candidate['duration'] * self::MILLISECONDS_PER_SECOND : null;
				foreach (array_unique([$candidate['title'], $candidate['title_short'] ?? $candidate['title']]) as $title) {
					if ($this->matcher->matches($listened, (string) $candidate['artist']['name'], (string) $title, $length, $strict)) {
						return $this->getTrack((int) $candidate['id']);
					}
				}
			}
		}

		return null;
	}

	/**
	 * @throws ServiceUnavailableException
	 */
	private function getTrack(int $id): ?ResolvedTrack
	{
		$track = $this->request('/track/' . $id);
		if (!isset($track['id'], $track['title'], $track['artist']['name'])) {
			return null;
		}

		$genres = [];
		if (isset($track['album']['id'])) {
			$album = $this->request('/album/' . (int) $track['album']['id']);
			foreach ($album['genres']['data'] ?? [] as $genre) {
				if (is_string($genre['name'] ?? null) && ($genre['name'] !== '')) {
					$genres[] = $genre['name'];
				}
			}
		}

		$url = is_string($track['link'] ?? null) ? $track['link'] : 'https://www.deezer.com/track/' . (int) $track['id'];

		return new ResolvedTrack(
			source: TrackSource::Deezer,
			sourceId: (string) $track['id'],
			artist: (string) $track['artist']['name'],
			title: (string) $track['title'],
			album: is_string($track['album']['title'] ?? null) ? $track['album']['title'] : null,
			length: isset($track['duration']) ? (int) $track['duration'] * self::MILLISECONDS_PER_SECOND : null,
			isrc: is_string($track['isrc'] ?? null) && ($track['isrc'] !== '') ? strtoupper($track['isrc']) : null,
			url: $url,
			albumImage: is_string($track['album']['cover_xl'] ?? null) ? $track['album']['cover_xl'] : null,
			releaseDate: is_string($track['release_date'] ?? null) && ($track['release_date'] !== '0000-00-00') ? $track['release_date'] : null,
			explicit: isset($track['explicit_lyrics']) ? (bool) $track['explicit_lyrics'] : null,
			genres: $genres,
			links: [$url],
		);
	}

	/**
	 * @return array Decoded response, empty when the object doesn't exist
	 * @throws ServiceUnavailableException
	 */
	private function request(string $path): array
	{
		$data = $this->client->get(self::API . $path) ?? [];

		if (isset($data['error'])) {
			if (in_array((int) ($data['error']['code'] ?? 0), self::TEMPORARY_ERRORS, true)) {
				throw new ServiceUnavailableException(sprintf('Deezer error for %s: %s', $path, $data['error']['message'] ?? ''));
			}
			return [];
		}

		return $data;
	}
}
