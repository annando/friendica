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
 * Search tracks at YouTube with the YouTube Data API. The search requires an API key.
 *
 * Only videos of the "Artist - Topic" channels are taken. YouTube creates these channels automatically
 * for the tracks that are distributed by labels, their videos contain the plain track and are the
 * tracks of YouTube Music.
 *
 * Every search costs 100 units of the daily quota, which is 10,000 units by default.
 *
 * @see https://developers.google.com/youtube/v3/docs/search/list
 */
final readonly class YouTube
{
	private const API = 'https://www.googleapis.com/youtube/v3';
	private const WEB = 'https://music.youtube.com/watch?v=';

	private const SEARCH_LIMIT = 10;

	/**
	 * Video category "Music"
	 */
	private const MUSIC_CATEGORY = 10;

	private const TOPIC_CHANNEL_SUFFIX = ' - Topic';

	/**
	 * An invalid API key, a disabled API or an exceeded quota
	 */
	private const REFUSED_CODES = ['400', '403'];

	private const MILLISECONDS_PER_SECOND = 1000;

	public function __construct(
		private JsonClient $client,
		private TrackMatcher $matcher,
		private IManageConfigValues $config,
	) {}

	/**
	 * @return bool true if an API key is configured
	 */
	public function isEnabled(): bool
	{
		return $this->getApiKey() !== '';
	}

	/**
	 * @throws ServiceUnavailableException
	 * @throws ServiceRefusedException
	 */
	public function search(TrackMetadata $listened): ?ResolvedTrack
	{
		if (!$this->isEnabled()) {
			return null;
		}

		$result = $this->client->get(self::API . '/search?' . http_build_query([
			'part'            => 'snippet',
			'type'            => 'video',
			'videoCategoryId' => self::MUSIC_CATEGORY,
			'maxResults'      => self::SEARCH_LIMIT,
			'q'               => $listened->artist . ' ' . $listened->title,
			'key'             => $this->getApiKey(),
		]), self::REFUSED_CODES) ?? [];

		$candidates = [];
		foreach ([true, false] as $strict) {
			foreach ($result['items'] ?? [] as $item) {
				$videoId = $item['id']['videoId']           ?? null;
				$channel = $item['snippet']['channelTitle'] ?? null;
				$title   = $item['snippet']['title']        ?? null;
				if (!is_string($videoId) || !is_string($channel) || !is_string($title) || !str_ends_with($channel, self::TOPIC_CHANNEL_SUFFIX)) {
					continue;
				}

				$artist = substr($channel, 0, -strlen(self::TOPIC_CHANNEL_SUFFIX));
				$title  = html_entity_decode($title, ENT_QUOTES | ENT_HTML5);
				if (!isset($candidates[$videoId]) && $this->matcher->matches($listened, $artist, $title, null, $strict)) {
					$candidates[$videoId] = ['artist' => $artist, 'title' => $title];
				}
			}
		}

		if (empty($candidates)) {
			return null;
		}

		return $this->getMatchingVideo($listened, $candidates);
	}

	/**
	 * The search results don't contain the length, so it is fetched for all candidates with one request
	 *
	 * @param array<string, array{artist: string, title: string}> $candidates Matching videos in the order of preference, indexed by the video id
	 * @throws ServiceUnavailableException
	 * @throws ServiceRefusedException
	 */
	private function getMatchingVideo(TrackMetadata $listened, array $candidates): ?ResolvedTrack
	{
		$result = $this->client->get(self::API . '/videos?' . http_build_query([
			'part' => 'snippet,contentDetails',
			'id'   => implode(',', array_keys($candidates)),
			'key'  => $this->getApiKey(),
		]), self::REFUSED_CODES) ?? [];

		$videos = [];
		foreach ($result['items'] ?? [] as $video) {
			if (is_string($video['id'] ?? null)) {
				$videos[$video['id']] = $video;
			}
		}

		foreach ($candidates as $videoId => $candidate) {
			if (!isset($videos[$videoId])) {
				continue;
			}

			$length = $this->getLength($videos[$videoId]['contentDetails']['duration'] ?? null);
			if ($this->matcher->matches($listened, $candidate['artist'], $candidate['title'], $length, false)) {
				return new ResolvedTrack(
					source: TrackSource::YouTube,
					sourceId: (string) $videoId,
					artist: $candidate['artist'],
					title: $candidate['title'],
					length: $length,
					url: self::WEB . $videoId,
					releaseDate: $this->getReleaseDate($videos[$videoId]['snippet']['description'] ?? null),
					links: [self::WEB . $videoId],
				);
			}
		}

		return null;
	}

	private function getApiKey(): string
	{
		return (string) $this->config->get('system', 'youtube_api_key');
	}

	/**
	 * @param mixed $duration Duration in the ISO 8601 format, e.g. "PT4M24S"
	 * @return ?int Length in milliseconds
	 */
	private function getLength(mixed $duration): ?int
	{
		if (!is_string($duration)) {
			return null;
		}

		try {
			$interval = new \DateInterval($duration);
		} catch (\Exception $e) {
			return null;
		}

		return ((($interval->d * 24 + $interval->h) * 60 + $interval->i) * 60 + $interval->s) * self::MILLISECONDS_PER_SECOND;
	}

	/**
	 * The descriptions of the videos in the topic channels contain a line "Released on: YYYY-MM-DD"
	 */
	private function getReleaseDate(mixed $description): ?string
	{
		if (is_string($description) && preg_match('/^Released on: (\d{4}-\d{2}-\d{2})$/m', $description, $matches)) {
			return $matches[1];
		}
		return null;
	}
}
