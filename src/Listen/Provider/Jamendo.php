<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Provider;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Exception\ServiceRefusedException;
use Friendica\Listen\Exception\ServiceUnavailableException;
use Friendica\Listen\ResolvedTrack;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;

/**
 * Search tracks at Jamendo, a platform for music under Creative Commons licenses. The search requires a client id.
 *
 * @see https://developer.jamendo.com/v3.0/tracks
 */
final readonly class Jamendo
{
	private const API = 'https://api.jamendo.com/v3.0/tracks/';

	private const SEARCH_LIMIT = 10;

	private const IMAGE_SIZE = 600;

	/**
	 * Jamendo reports errors with HTTP code 200, this error code means that the request should be repeated later.
	 * Every other error code means that the requests are refused, e.g. because of an invalid client id or the rate limit.
	 *
	 * @see https://developer.jamendo.com/v3.0/response-codes
	 */
	private const TEMPORARY_ERROR = 1;

	private const MILLISECONDS_PER_SECOND = 1000;

	public function __construct(
		private JsonClient $client,
		private TrackMatcher $matcher,
		private IManageConfigValues $config,
	) {}

	/**
	 * @return bool true if a client id is configured
	 */
	public function isEnabled(): bool
	{
		return $this->getClientId() !== '';
	}

	/**
	 * Singles have to be requested explicitly, since only tracks of albums are returned by default
	 *
	 * @throws ServiceUnavailableException
	 * @throws ServiceRefusedException
	 */
	public function search(TrackMetadata $listened): ?ResolvedTrack
	{
		if (!$this->isEnabled()) {
			return null;
		}

		$result = $this->client->get(self::API . '?' . http_build_query([
			'client_id' => $this->getClientId(),
			'format'    => 'json',
			'limit'     => self::SEARCH_LIMIT,
			'search'    => $listened->artist . ' ' . $listened->title,
			'type'      => 'single albumtrack',
			'include'   => 'musicinfo',
			'imagesize' => self::IMAGE_SIZE,
		])) ?? [];

		$code = (int) ($result['headers']['code'] ?? 0);
		if ($code === self::TEMPORARY_ERROR) {
			throw new ServiceUnavailableException('Jamendo error: ' . ($result['headers']['error_message'] ?? ''));
		} elseif ($code !== 0) {
			throw new ServiceRefusedException(sprintf('Jamendo error %d: %s', $code, $result['headers']['error_message'] ?? ''));
		}

		$candidates = array_filter($result['results'] ?? [], fn ($track): bool => is_array($track) && isset($track['id'], $track['name'], $track['artist_name'], $track['shareurl']));

		foreach ([true, false] as $strict) {
			foreach ($candidates as $track) {
				$length = isset($track['duration']) ? (int) $track['duration'] * self::MILLISECONDS_PER_SECOND : null;
				if ($this->matcher->matches($listened, (string) $track['artist_name'], (string) $track['name'], $length, $strict)) {
					return $this->createTrack($track);
				}
			}
		}

		return null;
	}

	private function getClientId(): string
	{
		return (string) $this->config->get('system', 'jamendo_client_id');
	}

	/**
	 * Singles have no album, but an image
	 */
	private function createTrack(array $track): ResolvedTrack
	{
		$image  = is_string($track['image'] ?? null) && ($track['image'] !== '') ? $track['image'] : null;
		$genres = array_values(array_filter($track['musicinfo']['tags']['genres'] ?? [], fn ($genre): bool => is_string($genre) && ($genre !== '')));

		return new ResolvedTrack(
			source: TrackSource::Jamendo,
			sourceId: (string) $track['id'],
			artist: (string) $track['artist_name'],
			title: (string) $track['name'],
			album: is_string($track['album_name'] ?? null) && ($track['album_name'] !== '') ? $track['album_name'] : null,
			length: isset($track['duration']) ? (int) $track['duration'] * self::MILLISECONDS_PER_SECOND : null,
			url: (string) $track['shareurl'],
			albumImage: $image,
			releaseDate: is_string($track['releasedate'] ?? null) && ($track['releasedate'] !== '') ? $track['releasedate'] : null,
			genres: $genres,
			links: [(string) $track['shareurl']],
		);
	}
}
