<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen\Provider;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Exception\ServiceRefusedException;
use Friendica\Listen\Provider\Jamendo;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use Friendica\Test\Unit\Listen\MusicServiceResponses;
use PHPUnit\Framework\TestCase;

/**
 * The search response is the sample response of the API documentation
 */
final class JamendoTest extends TestCase
{
	use MusicServiceResponses;

	private function createJamendo(string $clientId, string $response = 'jamendo-search.json'): Jamendo
	{
		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturnMap([['system', 'jamendo_client_id', null, $clientId]]);

		return new Jamendo($this->createJsonClient(['https://api.jamendo.com/v3.0/tracks/' => $response]), new TrackMatcher(), $config);
	}

	public function testWithoutClientIdNothingIsRequested(): void
	{
		$jamendo = $this->createJamendo('');

		self::assertFalse($jamendo->isEnabled());
		self::assertNull($jamendo->search(new TrackMetadata('fankel', 'mañana será tarde')));
		self::assertSame([], $this->requests);
	}

	public function testSearchReturnsTheTrack(): void
	{
		$track = $this->createJamendo('0123abcd')->search(new TrackMetadata('Fankel', 'Mañana será tarde', null, 270000));

		self::assertNotNull($track);
		self::assertSame(TrackSource::Jamendo, $track->source);
		self::assertSame('1848357', $track->sourceId);
		self::assertSame('fankel', $track->artist);
		self::assertSame('mañana será tarde', $track->title);
		self::assertSame('mañana será tarde', $track->album);
		self::assertSame(272000, $track->length);
		self::assertSame('https://www.jamendo.com/track/1848357', $track->url);
		self::assertSame('https://usercontent.jamendo.com?type=album&id=368084&width=300&trackid=1848357', $track->albumImage);
		self::assertSame('2021-04-11', $track->releaseDate);
		self::assertSame(['rock'], $track->genres);
		self::assertSame([$track->url], $track->links);
		self::assertStringContainsString('client_id=0123abcd&', $this->requests[0]);
		self::assertStringContainsString('&search=Fankel+Ma%C3%B1ana+ser%C3%A1+tarde&', $this->requests[0]);
	}

	public function testInvalidClientIdIsRefused(): void
	{
		$this->expectException(ServiceRefusedException::class);
		$this->expectExceptionMessage('Jamendo error 5');

		$this->createJamendo('invalid', 'jamendo-invalid-client.json')->search(new TrackMetadata('fankel', 'mañana será tarde'));
	}
}
