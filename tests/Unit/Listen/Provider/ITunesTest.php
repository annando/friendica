<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen\Provider;

use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Provider\ITunes;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use Friendica\Test\Unit\Listen\MusicServiceResponses;
use PHPUnit\Framework\TestCase;

final class ITunesTest extends TestCase
{
	use MusicServiceResponses;

	public function testSearchReturnsTheTrack(): void
	{
		$iTunes = new ITunes($this->createJsonClient(['https://itunes.apple.com/search' => 'itunes-search.json']), new TrackMatcher());

		$track = $iTunes->search(new TrackMetadata('Radiohead', 'Karma Police', null, 262000));

		self::assertNotNull($track);
		self::assertSame(TrackSource::ITunes, $track->source);
		self::assertSame('1097861836', $track->sourceId);
		self::assertSame('Radiohead', $track->artist);
		self::assertSame('Karma Police', $track->title);
		self::assertSame('OK Computer', $track->album);
		self::assertSame(264067, $track->length);
		self::assertNull($track->isrc);
		self::assertSame('https://music.apple.com/us/album/karma-police/1097861387?i=1097861836&uo=4', $track->url);
		self::assertStringEndsWith('/600x600bb.jpg', (string) $track->albumImage);
		self::assertSame('1997-05-21', $track->releaseDate);
		self::assertFalse($track->explicit);
		self::assertSame(['Alternative'], $track->genres);
		self::assertSame([$track->url], $track->links);
		self::assertSame('https://itunes.apple.com/search?term=Radiohead+Karma+Police&entity=song&limit=10', $this->requests[0]);
	}

	public function testSearchWithoutMatchingResult(): void
	{
		$iTunes = new ITunes($this->createJsonClient(['https://itunes.apple.com/search' => 'itunes-search.json']), new TrackMatcher());

		self::assertNull($iTunes->search(new TrackMetadata('Radiohead', 'No Surprises')));
	}
}
