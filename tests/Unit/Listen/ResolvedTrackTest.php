<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\ResolvedTrack;
use PHPUnit\Framework\TestCase;

final class ResolvedTrackTest extends TestCase
{
	public function testComplementedByKeepsOwnValuesAndAddsMissingOnes(): void
	{
		$musicBrainz = new ResolvedTrack(
			source: TrackSource::MusicBrainz,
			sourceId: '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3',
			artist: 'Radiohead',
			title: 'Karma Police',
			album: 'OK Computer',
			length: 262426,
			url: 'https://musicbrainz.org/recording/9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3',
			releaseDate: '1997-05-21',
			genres: ['alternative rock'],
			links: ['https://www.deezer.com/track/138539981', 'https://open.spotify.com/track/63OQupATfueTdZMWTxW03A'],
		);
		$deezer = new ResolvedTrack(
			source: TrackSource::Deezer,
			sourceId: '138539981',
			artist: 'Radiohead',
			title: 'Karma Police',
			album: 'OK Computer',
			length: 264000,
			isrc: 'GBAYE9701368',
			url: 'https://www.deezer.com/track/138539981',
			albumImage: 'https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg',
			releaseDate: '1997-05-28',
			explicit: false,
			genres: ['Alternative'],
			links: ['https://www.deezer.com/track/138539981'],
		);

		$track = $musicBrainz->complementedBy($deezer);

		self::assertSame(TrackSource::MusicBrainz, $track->source);
		self::assertSame(262426, $track->length);
		self::assertSame('1997-05-21', $track->releaseDate);
		self::assertSame(['alternative rock'], $track->genres);
		self::assertSame('GBAYE9701368', $track->isrc);
		self::assertSame($deezer->albumImage, $track->albumImage);
		self::assertFalse($track->explicit);
		self::assertSame(['https://www.deezer.com/track/138539981', 'https://open.spotify.com/track/63OQupATfueTdZMWTxW03A'], $track->links);
	}
}
