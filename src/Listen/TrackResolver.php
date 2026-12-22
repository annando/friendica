<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

use Friendica\Listen\Exception\ServiceUnavailableException;
use Friendica\Listen\Provider\Deezer;
use Friendica\Listen\Provider\MusicBrainz;
use Friendica\Listen\Repository\Track;
use Psr\Log\LoggerInterface;

/**
 * Finds the received tracks at the music services
 */
final readonly class TrackResolver
{
	public function __construct(
		private MusicBrainz $musicBrainz,
		private Deezer $deezer,
		private Track $tracks,
		private LoggerInterface $logger,
	) {}

	/**
	 * Search the received tracks that are due. When a music service isn't available, the remaining tracks are searched
	 * with the next call. The failed track is postponed, so that it can't block the others when only its request fails.
	 *
	 * @param int $limit Maximum number of tracks
	 * @throws \Exception
	 */
	public function resolveUnresolved(int $limit): void
	{
		foreach ($this->tracks->getUnresolved($limit) as $listenTrackId => $listened) {
			try {
				$track = $this->resolve($listened);
			} catch (ServiceUnavailableException $e) {
				$this->tracks->postpone($listenTrackId);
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
	 * A given MusicBrainz id is taken directly. Else the track is searched at Deezer, since its search results are ordered by
	 * popularity, and the exact recording is then fetched from MusicBrainz with the ISRC. Without a match
	 * the track is searched at MusicBrainz, since only its covers can be used for the ListenBrainz API.
	 *
	 * @throws ServiceUnavailableException
	 */
	public function resolve(TrackMetadata $listened): ?ResolvedTrack
	{
		$track = null;
		if ($listened->musicbrainzId !== null) {
			$track = $this->musicBrainz->lookup($listened->musicbrainzId, $listened);
			if (($track !== null) && ($track->albumImage !== null)) {
				return $track;
			}
		}

		$deezer = $this->deezer->search($listened);
		if ($deezer === null) {
			return $track ?? $this->musicBrainz->search($listened);
		}

		if (($track === null) && ($deezer->isrc !== null)) {
			$track = $this->musicBrainz->findByIsrc($deezer->isrc, $listened);
		}
		$track ??= $this->musicBrainz->search($listened);

		return $track?->complementedBy($deezer) ?? $deezer;
	}
}
