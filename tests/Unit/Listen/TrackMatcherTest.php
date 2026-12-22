<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrackMatcherTest extends TestCase
{
	public static function dataMatches(): array
	{
		return [
			'same track' => [
				'listened' => new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', 262000),
				'artist'   => 'Radiohead',
				'title'    => 'Karma Police',
				'length'   => 264000,
				'strict'   => true,
				'expected' => true,
			],
			'case and punctuation' => [
				'listened' => new TrackMetadata('Simon & Garfunkel', 'Mrs. Robinson'),
				'artist'   => 'simon and garfunkel',
				'title'    => 'Mrs Robinson',
				'length'   => null,
				'strict'   => true,
				'expected' => true,
			],
			'additional artist' => [
				'listened' => new TrackMetadata('Rose Gray feat. Jamie T', 'Blink Twice'),
				'artist'   => 'Rose Gray',
				'title'    => 'Blink Twice',
				'length'   => null,
				'strict'   => true,
				'expected' => true,
			],
			'other artist' => [
				'listened' => new TrackMetadata('Radiohead', 'Karma Police'),
				'artist'   => 'Karma Police Tribute Band',
				'title'    => 'Karma Police',
				'length'   => null,
				'strict'   => true,
				'expected' => false,
			],
			'artist in the title' => [
				'listened' => new TrackMetadata('deadmau5', 'Unlucky'),
				'artist'   => 'deadmau5',
				'title'    => 'Deadmau5 - Unlucky',
				'length'   => null,
				'strict'   => true,
				'expected' => true,
			],
			'other artist in the title' => [
				'listened' => new TrackMetadata('deadmau5', 'Unlucky'),
				'artist'   => 'deadmau5',
				'title'    => 'Kaskade - Unlucky',
				'length'   => null,
				'strict'   => true,
				'expected' => false,
			],
			'other title' => [
				'listened' => new TrackMetadata('Radiohead', 'Karma Police'),
				'artist'   => 'Radiohead',
				'title'    => 'No Surprises',
				'length'   => null,
				'strict'   => false,
				'expected' => false,
			],
			'length differs too much' => [
				'listened' => new TrackMetadata('Radiohead', 'Karma Police', null, 262000),
				'artist'   => 'Radiohead',
				'title'    => 'Karma Police',
				'length'   => 351000,
				'strict'   => true,
				'expected' => false,
			],
			'version is only ignored when not strict' => [
				'listened' => new TrackMetadata('Radiohead', 'Karma Police'),
				'artist'   => 'Radiohead',
				'title'    => 'Karma Police (Remastered)',
				'length'   => null,
				'strict'   => true,
				'expected' => false,
			],
			'version in brackets' => [
				'listened' => new TrackMetadata('Radiohead', 'Karma Police'),
				'artist'   => 'Radiohead',
				'title'    => 'Karma Police (Remastered)',
				'length'   => null,
				'strict'   => false,
				'expected' => true,
			],
			'version after a dash' => [
				'listened' => new TrackMetadata('Radiohead', 'Karma Police - 2017 Remaster'),
				'artist'   => 'Radiohead',
				'title'    => 'Karma Police',
				'length'   => null,
				'strict'   => false,
				'expected' => true,
			],
			'non latin characters' => [
				'listened' => new TrackMetadata('坂本龍一', 'Merry Christmas Mr. Lawrence'),
				'artist'   => '坂本龍一',
				'title'    => 'Merry Christmas Mr Lawrence',
				'length'   => null,
				'strict'   => true,
				'expected' => true,
			],
		];
	}

	#[DataProvider('dataMatches')]
	public function testMatches(TrackMetadata $listened, string $artist, string $title, ?int $length, bool $strict, bool $expected): void
	{
		self::assertSame($expected, (new TrackMatcher())->matches($listened, $artist, $title, $length, $strict));
	}

	public function testAlbumMatches(): void
	{
		$matcher = new TrackMatcher();

		self::assertTrue($matcher->albumMatches('OK Computer', 'ok computer'));
		self::assertFalse($matcher->albumMatches('OK Computer', 'OK Computer OKNOTOK 1997 2017'));
		self::assertFalse($matcher->albumMatches(null, 'OK Computer'));
		self::assertFalse($matcher->albumMatches('', ''));
	}
}
