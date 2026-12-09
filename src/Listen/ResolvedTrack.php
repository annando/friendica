<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

use Friendica\Listen\Enum\TrackSource;

/**
 * Track data as it is provided by a music service
 */
final readonly class ResolvedTrack
{
	/**
	 * @param TrackSource $source        Music service the data is from
	 * @param string      $sourceId      Id of the track at the music service
	 * @param string      $artist        Artist
	 * @param string      $title         Title of the track
	 * @param ?string     $album         Album
	 * @param ?int        $length        Length of the track in milliseconds
	 * @param ?string     $isrc          International Standard Recording Code
	 * @param ?string     $musicbrainzId MusicBrainz recording id
	 * @param string      $url           Link to the track at the music service
	 * @param ?string     $albumImage    Link to the album cover
	 * @param ?string     $releaseDate   Release date (YYYY, YYYY-MM or YYYY-MM-DD)
	 * @param ?bool       $explicit      The track has explicit lyrics
	 * @param string[]    $genres        Genres of the track
	 * @param string[]    $links         Links to the track at music services
	 */
	public function __construct(
		public TrackSource $source,
		public string $sourceId,
		public string $artist,
		public string $title,
		public ?string $album = null,
		public ?int $length = null,
		public ?string $isrc = null,
		public ?string $musicbrainzId = null,
		public string $url = '',
		public ?string $albumImage = null,
		public ?string $releaseDate = null,
		public ?bool $explicit = null,
		public array $genres = [],
		public array $links = [],
	) {}

	/**
	 * Complete the data with the data of the same track from another music service
	 *
	 * Values of this track are kept, only missing values are taken from the other track.
	 */
	public function complementedBy(self $other): self
	{
		return new self(
			$this->source,
			$this->sourceId,
			$this->artist,
			$this->title,
			$this->album         ?? $other->album,
			$this->length        ?? $other->length,
			$this->isrc          ?? $other->isrc,
			$this->musicbrainzId ?? $other->musicbrainzId,
			$this->url,
			$this->albumImage  ?? $other->albumImage,
			$this->releaseDate ?? $other->releaseDate,
			$this->explicit    ?? $other->explicit,
			$this->genres ?: $other->genres,
			array_values(array_unique(array_merge($this->links, $other->links))),
		);
	}
}
