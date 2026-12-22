<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol\ActivityPub;

use Friendica\App\BaseURL;
use Friendica\Listen\Scrobble;
use Friendica\Listen\TrackMetadata;
use Friendica\Protocol\ActivityPub\ListenTransmitter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ListenTransmitterTest extends TestCase
{
	private function createActivity(TrackMetadata $track): array
	{
		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('__toString')->willReturn('https://friendica.example');

		$owner = ['url' => 'https://friendica.example/profile/alice', 'nick' => 'alice'];

		return (new ListenTransmitter($baseUrl, new NullLogger()))->createActivity($owner, 'https://friendica.example/activity/7c1e', new Scrobble($track, 1766397000));
	}

	public function testActivityContainsTheTrack(): void
	{
		$activity = $this->createActivity(new TrackMetadata('Rose Gray', 'Blink Twice', 'Louder, Please', 200248, '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e'));

		self::assertSame('Listen', $activity['type']);
		self::assertSame('https://friendica.example/activity/7c1e', $activity['id']);
		self::assertSame('https://friendica.example/profile/alice', $activity['actor']);
		self::assertSame('2025-12-22T09:50:00Z', $activity['published']);
		self::assertSame(['https://www.w3.org/ns/activitystreams#Public'], $activity['to']);
		self::assertSame(['https://friendica.example/followers/alice'], $activity['cc']);
		self::assertContains('https://funkwhale.audio/ns', $activity['@context']);

		self::assertSame([
			'type'          => 'Track',
			'id'            => 'https://friendica.example/activity/7c1e#track',
			'name'          => 'Blink Twice',
			'artist_credit' => [[
				'type'       => 'ArtistCredit',
				'artist'     => ['type' => 'Artist', 'name' => 'Rose Gray'],
				'credit'     => 'Rose Gray',
				'joinphrase' => '',
				'index'      => 0,
			]],
			'album'         => ['type' => 'Album', 'name' => 'Louder, Please'],
			'duration'      => 'PT200.248S',
			'musicbrainzId' => '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e',
		], $activity['object']);
	}

	public function testMissingFieldsAreLeftOut(): void
	{
		$track = $this->createActivity(new TrackMetadata('Rose Gray', 'Blink Twice'))['object'];

		self::assertArrayNotHasKey('album', $track);
		self::assertArrayNotHasKey('duration', $track);
		self::assertArrayNotHasKey('musicbrainzId', $track);
	}

	public function testDurationOfFullSeconds(): void
	{
		self::assertSame('PT200S', $this->createActivity(new TrackMetadata('Rose Gray', 'Blink Twice', null, 200000))['object']['duration']);
	}
}
