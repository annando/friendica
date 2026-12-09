<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

use Friendica\Listen\Enum\MusicService;
use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Exception\ServiceRefusedException;
use Friendica\Listen\Exception\ServiceUnavailableException;
use Friendica\Listen\Provider\Audius;
use Friendica\Listen\Provider\Deezer;
use Friendica\Listen\Provider\ITunes;
use Friendica\Listen\Provider\Jamendo;
use Friendica\Listen\Provider\MusicBrainz;
use Friendica\Listen\Provider\YouTube;
use Friendica\Listen\Repository\Track;
use Psr\Log\LoggerInterface;

/**
 * Finds the received tracks at the music services
 */
final class TrackResolver
{
	/**
	 * @var array<int, bool> Music services that refused the requests during the current search, indexed by the TrackSource value
	 */
	private array $refused = [];

	public function __construct(
		private readonly MusicBrainz $musicBrainz,
		private readonly Deezer $deezer,
		private readonly ITunes $iTunes,
		private readonly Audius $audius,
		private readonly Jamendo $jamendo,
		private readonly YouTube $youTube,
		private readonly Track $tracks,
		private readonly LoggerInterface $logger,
	) {}

	/**
	 * Search the received tracks that are due. When a music service isn't available, the remaining tracks are searched with the next call.
	 *
	 * @param int $limit Maximum number of tracks
	 * @throws \Exception
	 */
	public function resolveUnresolved(int $limit): void
	{
		$this->refused = [];

		foreach ($this->tracks->getUnresolved($limit) as $listenTrackId => $listened) {
			try {
				$track = $this->resolve($listened);
			} catch (ServiceUnavailableException $e) {
				$this->logger->notice('Music service unavailable, the search is continued later', ['listen-track' => $listenTrackId, 'message' => $e->getMessage()]);
				return;
			}

			if ($track === null) {
				$this->tracks->postpone($listenTrackId);
				$this->logger->info('Track not found', ['listen-track' => $listenTrackId, 'artist' => $listened->artist, 'title' => $listened->title, 'album' => $listened->album]);
				continue;
			}

			$trackId = $this->tracks->store($track);
			if ($trackId === 0) {
				$this->logger->warning('Track could not be stored', ['listen-track' => $listenTrackId, 'source' => $track->source->name, 'source-id' => $track->sourceId]);
				continue;
			}

			$this->tracks->assign($listenTrackId, $trackId);
			$this->logger->info('Track found', ['listen-track' => $listenTrackId, 'track' => $trackId, 'source' => $track->source->name, 'source-id' => $track->sourceId, 'artist' => $listened->artist, 'title' => $listened->title]);
		}
	}

	/**
	 * Every track is also searched at Audius, so that the decentralised platform is offered next to the commercial services.
	 * Tracks that nobody else knows are searched at Jamendo and finally at YouTube, since its quota is small. A found track
	 * is complemented with the link to YouTube Music, if it doesn't contain a YouTube link yet.
	 *
	 * @throws ServiceUnavailableException
	 */
	public function resolve(TrackMetadata $listened): ?ResolvedTrack
	{
		$track = $this->complement($this->find($listened), MusicService::Audius, fn (): ?ResolvedTrack => $this->audius->search($listened));
		$track ??= $this->ask(TrackSource::Jamendo, fn (): ?ResolvedTrack => $this->jamendo->search($listened));

		if (!$this->youTube->isEnabled()) {
			return $track;
		}

		return $this->complement($track, MusicService::YouTube, fn (): ?ResolvedTrack => $this->ask(TrackSource::YouTube, fn (): ?ResolvedTrack => $this->youTube->search($listened)));
	}

	/**
	 * A given MusicBrainz id is taken directly. Else the track is searched at Deezer, since its search results are ordered by
	 * popularity, and the exact recording is then fetched from MusicBrainz with the ISRC. Tracks that Deezer doesn't know are
	 * searched at MusicBrainz and iTunes.
	 *
	 * @throws ServiceUnavailableException
	 */
	private function find(TrackMetadata $listened): ?ResolvedTrack
	{
		if ($listened->musicbrainzId !== null) {
			$track = $this->musicBrainz->lookup($listened->musicbrainzId, $listened);
			if ($track !== null) {
				return $track;
			}
		}

		$deezer = $this->deezer->search($listened);
		if ($deezer !== null) {
			$track = ($deezer->isrc !== null) ? $this->musicBrainz->findByIsrc($deezer->isrc, $listened, $deezer->albumImage) : null;
			return ($track !== null) ? $track->complementedBy($deezer) : $deezer;
		}

		return $this->musicBrainz->search($listened) ?? $this->iTunes->search($listened);
	}

	/**
	 * Complement the track with the search result of a music service, if it doesn't contain a link to that service yet.
	 * Without a track, the search result is taken.
	 *
	 * @param callable(): ?ResolvedTrack $search
	 * @throws ServiceUnavailableException
	 */
	private function complement(?ResolvedTrack $track, MusicService $service, callable $search): ?ResolvedTrack
	{
		if (($track !== null) && $this->hasLink($track, $service)) {
			return $track;
		}

		$other = $search();
		if (($track === null) || ($other === null)) {
			return $track ?? $other;
		}

		return $track->complementedBy($other);
	}

	/**
	 * Ask a music service that requires credentials. When it refuses the requests, it isn't asked again during the current search.
	 *
	 * @param callable(): ?ResolvedTrack $search
	 * @throws ServiceUnavailableException
	 */
	private function ask(TrackSource $source, callable $search): ?ResolvedTrack
	{
		if (isset($this->refused[$source->value])) {
			return null;
		}

		try {
			return $search();
		} catch (ServiceRefusedException $e) {
			$this->refused[$source->value] = true;
			$this->logger->warning('Music service refused the request, check the credentials and the quota', ['source' => $source->name, 'message' => $e->getMessage()]);
			return null;
		}
	}

	private function hasLink(ResolvedTrack $track, MusicService $service): bool
	{
		foreach ($track->links as $link) {
			if (MusicService::fromUrl($link) === $service) {
				return true;
			}
		}
		return false;
	}
}
