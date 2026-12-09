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
use Friendica\Listen\Provider\YouTube;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use Friendica\Test\Unit\Listen\MusicServiceResponses;
use PHPUnit\Framework\TestCase;

/**
 * The search and video responses are built after the API documentation, the error response is a real one
 */
final class YouTubeTest extends TestCase
{
	use MusicServiceResponses;

	private const API_KEY = 'AIzaTestKey';

	private function createYouTube(string $apiKey, array $responses = [
		'https://www.googleapis.com/youtube/v3/search' => 'youtube-search.json',
		'https://www.googleapis.com/youtube/v3/videos' => 'youtube-videos.json',
	]): YouTube
	{
		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturnMap([['system', 'youtube_api_key', null, $apiKey]]);

		return new YouTube($this->createJsonClient($responses), new TrackMatcher(), $config);
	}

	public function testWithoutApiKeyNothingIsRequested(): void
	{
		$youTube = $this->createYouTube('');

		self::assertFalse($youTube->isEnabled());
		self::assertNull($youTube->search(new TrackMetadata('Radiohead', 'Karma Police')));
		self::assertSame([], $this->requests);
	}

	public function testOnlyTheVideoOfTheTopicChannelIsTaken(): void
	{
		$track = $this->createYouTube(self::API_KEY)->search(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', 264067));

		self::assertNotNull($track);
		self::assertSame(TrackSource::YouTube, $track->source);
		self::assertSame('topicKarma1', $track->sourceId);
		self::assertSame('Radiohead', $track->artist);
		self::assertSame('Karma Police', $track->title);
		self::assertSame(264000, $track->length);
		self::assertSame('1997-05-21', $track->releaseDate);
		self::assertSame('https://music.youtube.com/watch?v=topicKarma1', $track->url);
		self::assertSame([$track->url], $track->links);
		self::assertStringContainsString('videoCategoryId=10&', $this->requests[0]);
		self::assertStringContainsString('&id=topicKarma1&', $this->requests[1]);
	}

	public function testDifferentLengthDoesntMatch(): void
	{
		self::assertNull($this->createYouTube(self::API_KEY)->search(new TrackMetadata('Radiohead', 'Karma Police', null, 200000)));
	}

	public function testTitlesAreDecoded(): void
	{
		$this->createYouTube(self::API_KEY)->search(new TrackMetadata('Radiohead', 'Let Down & Lucky'));

		self::assertStringContainsString('&id=topicLucky1&', $this->requests[1]);
	}

	public function testWithoutMatchingTopicVideoNoLengthIsRequested(): void
	{
		self::assertNull($this->createYouTube(self::API_KEY)->search(new TrackMetadata('Radiohead', 'No Surprises')));
		self::assertCount(1, $this->requests);
	}

	public function testInvalidApiKeyIsRefusedWithoutRevealingTheKey(): void
	{
		$youTube = $this->createYouTube(self::API_KEY, ['https://www.googleapis.com/youtube/v3/search' => [400, 'youtube-key-invalid.json']]);

		try {
			$youTube->search(new TrackMetadata('Radiohead', 'Karma Police'));
			self::fail('The request should be refused');
		} catch (ServiceRefusedException $e) {
			self::assertStringContainsString('API key not valid', $e->getMessage());
			self::assertStringNotContainsString(self::API_KEY, $e->getMessage());
		}
	}
}
