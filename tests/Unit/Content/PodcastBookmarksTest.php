<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content;

use Friendica\Content\PodcastBookmarks;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use PHPUnit\Framework\TestCase;

class PodcastBookmarksTest extends TestCase
{
	private array $stored = [];

	private function createBookmarks(): PodcastBookmarks
	{
		$pConfig = $this->createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturnCallback(fn (int $uid, string $cat, string $key, $default = null) => $this->stored[$uid] ?? $default);
		$pConfig->method('set')->willReturnCallback(function (int $uid, string $cat, string $key, $value): bool {
			$this->stored[$uid] = $value;
			return true;
		});

		return new PodcastBookmarks($pConfig);
	}

	public function testSetStoresTheNewestFirst(): void
	{
		$bookmarks = $this->createBookmarks();
		$bookmarks->set(1, 100, 5000, 'first');
		$bookmarks->set(1, 200, 7000, 'second');
		$bookmarks->set(1, 100, 9000, 'again');

		$stored = $bookmarks->get(1);
		self::assertSame([100, 200], array_keys($stored));
		self::assertSame(9000, $stored[100]['position']);
		self::assertSame('again', $stored[100]['comment']);
	}

	public function testSetKeepsTheLimit(): void
	{
		$bookmarks = $this->createBookmarks();
		for ($uriId = 1; $uriId <= PodcastBookmarks::LIMIT + 5; $uriId++) {
			$bookmarks->set(1, $uriId, 1000, '');
		}

		$stored = $bookmarks->get(1);
		self::assertCount(PodcastBookmarks::LIMIT, $stored);
		self::assertSame(PodcastBookmarks::LIMIT + 5, array_key_first($stored));
		self::assertArrayNotHasKey(5, $stored);
	}

	public function testDelete(): void
	{
		$bookmarks = $this->createBookmarks();
		$bookmarks->set(1, 100, 5000, '');
		$bookmarks->set(1, 200, 7000, '');
		$bookmarks->delete(1, 100);

		self::assertSame([200], array_keys($bookmarks->get(1)));
	}
}
