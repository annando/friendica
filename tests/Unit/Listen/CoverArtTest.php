<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Listen\CoverArt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CoverArtTest extends TestCase
{
	private const URL = 'https://coverartarchive.org/release/30702389-5c67-4438-9ea0-2351c8de0f1d/43287476628-500.jpg';

	public function testIdsAreReadFromTheLink(): void
	{
		$cover = CoverArt::fromUrl(self::URL);

		self::assertSame('30702389-5c67-4438-9ea0-2351c8de0f1d', $cover?->releaseMbid);
		self::assertSame(43287476628, $cover->id);
		self::assertSame(self::URL, $cover->getUrl());
	}

	/**
	 * @return array<string, array{?string}>
	 */
	public static function dataOtherLinks(): array
	{
		return [
			'no cover'                  => [null],
			'cover of Deezer'           => ['https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg'],
			'release group without ids' => ['https://coverartarchive.org/release-group/b1392450-e666-3926-a536-22c65f834433/front-500'],
		];
	}

	#[DataProvider('dataOtherLinks')]
	public function testOtherLinksHaveNoIds(?string $url): void
	{
		self::assertNull(CoverArt::fromUrl($url));
	}
}
