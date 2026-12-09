<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen\Enum;

use Friendica\Listen\Enum\MusicService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MusicServiceTest extends TestCase
{
	/**
	 * The links are taken from the url relations of a MusicBrainz recording
	 */
	public static function dataUrls(): array
	{
		return [
			'spotify'       => ['https://open.spotify.com/track/63OQupATfueTdZMWTxW03A', MusicService::Spotify, '63OQupATfueTdZMWTxW03A'],
			'deezer'        => ['https://www.deezer.com/track/138539981', MusicService::Deezer, '138539981'],
			'youtube'       => ['https://www.youtube.com/watch?v=1uYWYWPc9HU', MusicService::YouTube, '1uYWYWPc9HU'],
			'youtube short' => ['https://youtu.be/1uYWYWPc9HU', MusicService::YouTube, '1uYWYWPc9HU'],
			'apple song'    => ['https://music.apple.com/gb/song/1097861836', MusicService::AppleMusic, '1097861836'],
			'apple album'   => ['https://music.apple.com/us/album/karma-police/1097861387?i=1097861836&uo=4', MusicService::AppleMusic, '1097861836'],
			'tidal'         => ['https://tidal.com/track/58990516', MusicService::Tidal, '58990516'],
			'soundcloud'    => ['https://soundcloud.com/radiohead/karma-police', MusicService::SoundCloud, null],
			'bandcamp'      => ['https://artist.bandcamp.com/track/song', MusicService::Bandcamp, null],
			'audius'        => ['https://audius.co/deadmau5/deadmau5-unlucky-work-in-progress-333797', MusicService::Audius, null],
			'jamendo'       => ['https://www.jamendo.com/track/1848357', MusicService::Jamendo, '1848357'],
			'deezer artist' => ['https://www.deezer.com/artist/399', MusicService::Deezer, null],
			'unknown'       => ['https://example.com/track/1', null, null],
		];
	}

	#[DataProvider('dataUrls')]
	public function testFromUrl(string $url, ?MusicService $service, ?string $id): void
	{
		self::assertSame($service, MusicService::fromUrl($url));
		self::assertSame($id, $service?->getIdFromUrl($url));
	}

	public function testEveryServiceHasAName(): void
	{
		foreach (MusicService::cases() as $service) {
			self::assertNotSame('', $service->getName());
		}
		self::assertSame('Apple Music', MusicService::AppleMusic->getName());
	}
}
