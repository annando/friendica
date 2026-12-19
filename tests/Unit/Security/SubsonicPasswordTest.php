<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Security;

use Friendica\Security\SubsonicPassword;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SubsonicPasswordTest extends TestCase
{
	public static function dataMatches(): array
	{
		return [
			'plain'              => ['secret', 'secret', null, null, true],
			'wrong plain'        => ['secret', 'other', null, null, false],
			'token'              => ['secret', null, md5('secret' . 'c19b2d'), 'c19b2d', true],
			'token upper case'   => ['secret', null, strtoupper(md5('secret' . 'c19b2d')), 'c19b2d', true],
			'wrong token'        => ['secret', null, md5('other' . 'c19b2d'), 'c19b2d', false],
			'token without salt' => ['secret', null, md5('secret'), null, false],
			'token, empty salt'  => ['secret', null, md5('secret'), '', false],
			'no credentials'     => ['secret', null, null, null, false],
			'no password set'    => ['', '', null, null, false],
			'no password, token' => ['', null, md5('c19b2d'), 'c19b2d', false],
		];
	}

	#[DataProvider('dataMatches')]
	public function testMatches(string $password, ?string $plain, ?string $token, ?string $salt, bool $expected): void
	{
		self::assertSame($expected, SubsonicPassword::matches($password, $plain, $token, $salt));
	}
}
