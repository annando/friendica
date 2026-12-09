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
 * Fetch and search recordings at MusicBrainz, album covers are taken from the Cover Art Archive
 *
 * @see https://musicbrainz.org/doc/MusicBrainz_API
 * @see https://musicbrainz.org/doc/Cover_Art_Archive/API
 */
final class MusicBrainz
{
	private const API = 'https://musicbrainz.org/ws/2';

	private const COVER_ART_ARCHIVE = 'https://coverartarchive.org/release-group/';

	private const RECORDING_URL = 'https://musicbrainz.org/recording/';

	private const INCLUDES = 'artist-credits+releases+release-groups+isrcs+url-rels+genres';

	private const SEARCH_LIMIT = 25;

	/**
	 * Search results below this score (0-100) are too uncertain
	 */
	private const MIN_SCORE = 90;

	private const OFFICIAL = 'Official';

	/**
	 * Release group types that are preferred for the album of a track, in this order
	 */
	private const PREFERRED_TYPES = ['Album', 'EP', 'Single'];

	/**
	 * MusicBrainz often answers "service unavailable" when it is busy, so a request is repeated after a pause
	 */
	private const MAX_ATTEMPTS = 3;

	/**
	 * The pause before a repeated request, as a multiple of the minimum time between two requests
	 */
	private const RETRY_PAUSE_FACTOR = 3;

	private float $lastRequest = 0.0;

	/**
	 * @param int $interval Minimum time between two requests in microseconds. MusicBrainz documents one request per second,
	 *                      but often rejects requests in this interval.
	 */
	public function __construct(
		private readonly JsonClient $client,
		private readonly TrackMatcher $matcher,
		private readonly int $interval = 2000000,
	) {}

	/**
	 * @param string        $musicbrainzId MusicBrainz recording id
	 * @param TrackMetadata $listened      Track as received in the listen activity, used to select the album
	 * @param ?string       $albumImage    Album cover from another source, the Cover Art Archive isn't requested when it is set
	 * @param ?string       $isrc          ISRC the recording had been found with
	 * @throws ServiceUnavailableException
	 */
	public function lookup(string $musicbrainzId, TrackMetadata $listened, ?string $albumImage = null, ?string $isrc = null): ?ResolvedTrack
	{
		$recording = $this->request('/recording/' . rawurlencode($musicbrainzId) . '?' . http_build_query(['fmt' => 'json', 'inc' => self::INCLUDES], '', '&', PHP_QUERY_RFC3986));
		if (!isset($recording['id'], $recording['title'])) {
			return null;
		}

		$release = $this->selectRelease($recording['releases'] ?? [], $listened);

		if (($albumImage === null) && isset($release['release-group']['id'])) {
			$cover = self::COVER_ART_ARCHIVE . rawurlencode((string) $release['release-group']['id']) . '/front-500';
			if ($this->client->exists($cover)) {
				$albumImage = $cover;
			}
		}

		$isrcs = array_values(array_filter($recording['isrcs'] ?? [], is_string(...)));

		$links = [];
		foreach ($recording['relations'] ?? [] as $relation) {
			if (is_string($relation['url']['resource'] ?? null)) {
				$links[] = $relation['url']['resource'];
			}
		}
		$links = array_values(array_unique($links));

		$genres = array_filter($recording['genres'] ?? [], fn ($genre): bool => is_string($genre['name'] ?? null) && ($genre['name'] !== ''));
		usort($genres, fn (array $a, array $b): int => (int) ($b['count'] ?? 0) <=> (int) ($a['count'] ?? 0));

		return new ResolvedTrack(
			source: TrackSource::MusicBrainz,
			sourceId: (string) $recording['id'],
			artist: $this->getArtist($recording['artist-credit'] ?? []),
			title: (string) $recording['title'],
			album: is_string($release['title'] ?? null) ? $release['title'] : null,
			length: isset($recording['length']) ? (int) $recording['length'] : null,
			isrc: (($isrc !== null) && in_array($isrc, $isrcs, true)) ? $isrc : ($isrcs[0] ?? null),
			musicbrainzId: (string) $recording['id'],
			url: self::RECORDING_URL . $recording['id'],
			albumImage: $albumImage,
			releaseDate: is_string($recording['first-release-date'] ?? null) && ($recording['first-release-date'] !== '') ? $recording['first-release-date'] : null,
			genres: array_column($genres, 'name'),
			links: $links,
		);
	}

	/**
	 * An ISRC can belong to several recordings, only one that matches the listened track is taken
	 *
	 * @param ?string $albumImage Album cover from another source, the Cover Art Archive isn't requested when it is set
	 * @throws ServiceUnavailableException
	 */
	public function findByIsrc(string $isrc, TrackMetadata $listened, ?string $albumImage = null): ?ResolvedTrack
	{
		$result = $this->request('/isrc/' . rawurlencode($isrc) . '?' . http_build_query(['fmt' => 'json', 'inc' => 'artist-credits'], '', '&', PHP_QUERY_RFC3986));

		foreach ($result['recordings'] ?? [] as $recording) {
			if (!isset($recording['id'], $recording['title'])) {
				continue;
			}
			$length = isset($recording['length']) ? (int) $recording['length'] : null;
			if ($this->matcher->matches($listened, $this->getArtist($recording['artist-credit'] ?? []), (string) $recording['title'], $length, false)) {
				return $this->lookup((string) $recording['id'], $listened, $albumImage, $isrc);
			}
		}

		return null;
	}

	/**
	 * The search finds bootlegs, live versions and compilations as well, so a recording on an official release is taken.
	 * A recording without one is only taken when it is the only matching result.
	 *
	 * @throws ServiceUnavailableException
	 */
	public function search(TrackMetadata $listened): ?ResolvedTrack
	{
		$query  = 'artist:"' . $this->escape($listened->artist) . '" AND recording:"' . $this->escape($listened->title) . '"';
		$result = $this->request('/recording?' . http_build_query(['query' => $query, 'fmt' => 'json', 'limit' => self::SEARCH_LIMIT], '', '&', PHP_QUERY_RFC3986));

		$candidates = array_filter($result['recordings'] ?? [], fn ($recording): bool => isset($recording['id'], $recording['title']) && ((int) ($recording['score'] ?? 0) >= self::MIN_SCORE));

		foreach ([true, false] as $strict) {
			$matching = array_filter($candidates, fn (array $recording): bool => $this->matcher->matches(
				$listened,
				$this->getArtist($recording['artist-credit'] ?? []),
				(string) $recording['title'],
				isset($recording['length']) ? (int) $recording['length'] : null,
				$strict,
			));
			if (empty($matching)) {
				continue;
			}

			$official = array_filter($matching, fn (array $recording): bool => $this->hasOfficialRelease($recording['releases'] ?? []));
			if (!empty($official)) {
				return $this->lookup((string) reset($official)['id'], $listened);
			}

			// Popular tracks have lots of bootleg recordings with the same score, then the search is too uncertain
			if (count($matching) === 1) {
				return $this->lookup((string) reset($matching)['id'], $listened);
			}

			return null;
		}

		return null;
	}

	/**
	 * The album that had been listened to is taken, else the first official album, EP or single without secondary types like "Live" or "Compilation"
	 *
	 * @return array Release, empty if there is none
	 */
	private function selectRelease(array $releases, TrackMetadata $listened): array
	{
		$releases = array_filter($releases, fn ($release): bool => is_array($release) && is_string($release['title'] ?? null));

		foreach ($releases as $release) {
			if ($this->matcher->albumMatches($listened->album, $release['title'])) {
				return $release;
			}
		}

		$official = array_filter($releases, $this->isOfficialRelease(...));
		usort($official, fn (array $a, array $b): int => [$this->getTypePriority($a), (string) ($a['date'] ?? '9999')] <=> [$this->getTypePriority($b), (string) ($b['date'] ?? '9999')]);

		return reset($official) ?: (reset($releases) ?: []);
	}

	private function hasOfficialRelease(array $releases): bool
	{
		foreach ($releases as $release) {
			if (is_array($release) && $this->isOfficialRelease($release)) {
				return true;
			}
		}
		return false;
	}

	private function isOfficialRelease(array $release): bool
	{
		return (($release['status'] ?? '') === self::OFFICIAL) && empty($release['release-group']['secondary-types']);
	}

	private function getTypePriority(array $release): int
	{
		$priority = array_search($release['release-group']['primary-type'] ?? '', self::PREFERRED_TYPES, true);
		return ($priority === false) ? count(self::PREFERRED_TYPES) : $priority;
	}

	/**
	 * Artist credits like "Artist A" with the join phrase " feat. " and "Artist B"
	 */
	private function getArtist(array $credits): string
	{
		$artist = '';
		foreach ($credits as $credit) {
			if (is_string($credit['name'] ?? null)) {
				$artist .= $credit['name'] . (is_string($credit['joinphrase'] ?? null) ? $credit['joinphrase'] : '');
			}
		}
		return trim($artist);
	}

	/**
	 * Escape a phrase for the Lucene query syntax
	 */
	private function escape(string $phrase): string
	{
		return addcslashes($phrase, '\\"');
	}

	/**
	 * @return array Decoded response, empty when the object doesn't exist
	 * @throws ServiceUnavailableException
	 */
	private function request(string $path): array
	{
		for ($attempt = 1; ; ++$attempt) {
			$wait = (int) (($this->lastRequest + $this->interval / 1000000 - microtime(true)) * 1000000);
			if ($wait > 0) {
				usleep($wait);
			}
			$this->lastRequest = microtime(true);

			try {
				return $this->client->get(self::API . $path) ?? [];
			} catch (ServiceUnavailableException $e) {
				if ($attempt >= self::MAX_ATTEMPTS) {
					throw $e;
				}
				usleep($this->interval * self::RETRY_PAUSE_FACTOR);
			}
		}
	}
}
