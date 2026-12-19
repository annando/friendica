<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Module\Api\Subsonic;

use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Module\Api\Subsonic\Podcast;
use Friendica\Network\Entity\MimeType;
use Friendica\Util\Proxy;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PodcastTest extends TestCase
{
	public static function dataId(): array
	{
		return [
			'channel'        => ['pc-123', Podcast::CHANNEL_PREFIX, 123],
			'episode'        => ['ep-456', Podcast::EPISODE_PREFIX, 456],
			'other prefix'   => ['ep-456', Podcast::CHANNEL_PREFIX, null],
			'without number' => ['pc-', Podcast::CHANNEL_PREFIX, null],
			'negative'       => ['pc--1', Podcast::CHANNEL_PREFIX, null],
			'music id'       => ['123', Podcast::EPISODE_PREFIX, null],
		];
	}

	#[DataProvider('dataId')]
	public function testParseId(string $id, string $prefix, ?int $expected): void
	{
		self::assertSame($expected, Podcast::parseId($id, $prefix));
	}

	public static function dataProxySize(): array
	{
		return [
			'original' => [0, Proxy::SIZE_LARGE],
			'micro'    => [48, Proxy::SIZE_MICRO],
			'thumb'    => [64, Proxy::SIZE_THUMB],
			'small'    => [300, Proxy::SIZE_SMALL],
			'medium'   => [500, Proxy::SIZE_MEDIUM],
			'large'    => [2000, Proxy::SIZE_LARGE],
		];
	}

	#[DataProvider('dataProxySize')]
	public function testGetProxySize(int $pixels, string $expected): void
	{
		self::assertSame($expected, Podcast::getProxySize($pixels));
	}

	public static function dataSuffix(): array
	{
		return [
			'extension'          => ['https://example.org/episode.MP3', 'audio', 'mpeg', 'mp3'],
			'extension in query' => ['https://example.org/episode.m4a?source=feed', 'audio', 'mp4', 'm4a'],
			'mimetype'           => ['https://example.org/download/12345', 'audio', 'mpeg', 'mp3'],
			'unknown mimetype'   => ['https://example.org/download/12345', 'audio', 'x-wav', 'x-wav'],
		];
	}

	#[DataProvider('dataSuffix')]
	public function testGetSuffix(string $url, string $type, string $subtype, string $expected): void
	{
		$media = new PostMedia(1, new Uri($url), PostMedia::TYPE_AUDIO, new MimeType($type, $subtype), null);

		self::assertSame($expected, Podcast::getSuffix($media));
	}
}
