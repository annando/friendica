<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen\Provider;

use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Exception\ServiceUnavailableException;
use Friendica\Listen\Provider\Deezer;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use Friendica\Test\Unit\Listen\MusicServiceResponses;
use PHPUnit\Framework\TestCase;

final class DeezerTest extends TestCase
{
	use MusicServiceResponses;

	private const RESPONSES = [
		'https://api.deezer.com/search' => 'deezer-search.json',
		'https://api.deezer.com/track/' => 'deezer-track.json',
		'https://api.deezer.com/album/' => 'deezer-album.json',
	];

	public function testSearchReturnsTheTrackWithItsDetails(): void
	{
		$deezer = new Deezer($this->createJsonClient(self::RESPONSES), new TrackMatcher());

		$track = $deezer->search(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', 264067));

		self::assertNotNull($track);
		self::assertSame(TrackSource::Deezer, $track->source);
		self::assertSame('138539981', $track->sourceId);
		self::assertSame('Radiohead', $track->artist);
		self::assertSame('Karma Police', $track->title);
		self::assertSame('OK Computer', $track->album);
		self::assertSame(264000, $track->length);
		self::assertSame('GBAYE9701368', $track->isrc);
		self::assertSame('https://www.deezer.com/track/138539981', $track->url);
		self::assertSame('https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg', $track->albumImage);
		self::assertSame('1997-05-28', $track->releaseDate);
		self::assertFalse($track->explicit);
		self::assertSame(['Alternative'], $track->genres);
		self::assertSame(['https://www.deezer.com/track/138539981'], $track->links);

		self::assertSame('https://api.deezer.com/search?q=Radiohead+Karma+Police&limit=10', $this->requests[0]);
		self::assertSame('https://api.deezer.com/track/138539981', $this->requests[1]);
		self::assertSame('https://api.deezer.com/album/14879699', $this->requests[2]);
	}

	public function testSearchWithoutMatchingResult(): void
	{
		$deezer = new Deezer($this->createJsonClient(self::RESPONSES), new TrackMatcher());

		self::assertNull($deezer->search(new TrackMetadata('Radiohead', 'No Surprises')));
		self::assertCount(1, $this->requests);
	}

	public function testQuotaErrorMeansTheServiceIsUnavailable(): void
	{
		$deezer = new Deezer($this->createJsonClient(['https://api.deezer.com/search' => 'deezer-quota.json']), new TrackMatcher());

		$this->expectException(ServiceUnavailableException::class);
		$deezer->search(new TrackMetadata('Radiohead', 'Karma Police'));
	}

	public function testRejectedRequestMeansTheServiceIsUnavailable(): void
	{
		$deezer = new Deezer($this->createJsonClient(['https://api.deezer.com/search' => self::UNAVAILABLE]), new TrackMatcher());

		$this->expectException(ServiceUnavailableException::class);
		$deezer->search(new TrackMetadata('Radiohead', 'Karma Police'));
	}
}
