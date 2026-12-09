<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen\Provider;

use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Provider\Audius;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use Friendica\Test\Unit\Listen\MusicServiceResponses;
use PHPUnit\Framework\TestCase;

final class AudiusTest extends TestCase
{
	use MusicServiceResponses;

	private function createAudius(): Audius
	{
		return new Audius($this->createJsonClient(['https://api.audius.co/v1/tracks/search' => 'audius-search.json']), new TrackMatcher());
	}

	public function testSearchReturnsTheTrackWithoutTheArtistInTheTitle(): void
	{
		$track = $this->createAudius()->search(new TrackMetadata('deadmau5', 'Unlucky (Work in progress)', null, 362000));

		self::assertNotNull($track);
		self::assertSame(TrackSource::Audius, $track->source);
		self::assertSame('QxamW', $track->sourceId);
		self::assertSame('deadmau5', $track->artist);
		self::assertSame('Unlucky (Work in progress)', $track->title);
		self::assertSame(362000, $track->length);
		self::assertNull($track->isrc);
		self::assertSame('https://audius.co/deadmau5/deadmau5-unlucky-work-in-progress-333797', $track->url);
		self::assertStringEndsWith('/480x480.jpg', (string) $track->albumImage);
		self::assertSame('2021-04-02', $track->releaseDate);
		self::assertSame(['Electronic'], $track->genres);
		self::assertSame([$track->url], $track->links);
		self::assertSame('https://api.audius.co/v1/tracks/search?query=deadmau5+Unlucky+%28Work+in+progress%29&app_name=Friendica', $this->requests[0]);
	}

	public function testVersionIsIgnored(): void
	{
		self::assertSame('QxamW', $this->createAudius()->search(new TrackMetadata('deadmau5', 'Unlucky'))?->sourceId);
	}

	public function testRemixOfAnotherArtistDoesntMatch(): void
	{
		self::assertNull($this->createAudius()->search(new TrackMetadata('deadmau5', 'Unlucky', null, 206000)));
	}
}
