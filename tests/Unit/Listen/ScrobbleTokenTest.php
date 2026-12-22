<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Listen\ScrobbleToken;
use PHPUnit\Framework\TestCase;

final class ScrobbleTokenTest extends TestCase
{
	private array $values = [];

	private function scrobbleToken(): ScrobbleToken
	{
		$pConfig = $this->createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturnCallback(fn (int $uid, string $cat, string $key, $default = null) => $this->values[$uid][$cat][$key] ?? $default);
		$pConfig->method('set')->willReturnCallback(function (int $uid, string $cat, string $key, $value): bool {
			$this->values[$uid][$cat][$key] = $value;
			return true;
		});
		$pConfig->method('delete')->willReturnCallback(function (int $uid, string $cat, string $key): bool {
			unset($this->values[$uid][$cat][$key]);
			return true;
		});

		return new ScrobbleToken($pConfig);
	}

	public function testCreatedTokenBelongsToTheUser(): void
	{
		$scrobbleToken = $this->scrobbleToken();
		$token         = $scrobbleToken->create(42);

		self::assertMatchesRegularExpression('/^42-[0-9a-f]{48}$/', $token);
		self::assertSame($token, $scrobbleToken->get(42));
		self::assertSame(42, $scrobbleToken->getUserId($token));
	}

	public function testNewTokenReplacesThePreviousOne(): void
	{
		$scrobbleToken = $this->scrobbleToken();
		$previous      = $scrobbleToken->create(42);
		$token         = $scrobbleToken->create(42);

		self::assertSame(0, $scrobbleToken->getUserId($previous));
		self::assertSame(42, $scrobbleToken->getUserId($token));
	}

	public function testRemovedTokenIsInvalid(): void
	{
		$scrobbleToken = $this->scrobbleToken();
		$token         = $scrobbleToken->create(42);

		$scrobbleToken->remove(42);

		self::assertNull($scrobbleToken->get(42));
		self::assertSame(0, $scrobbleToken->getUserId($token));
	}

	public function testTokenOfAnotherUserIsInvalid(): void
	{
		$scrobbleToken = $this->scrobbleToken();
		$token         = $scrobbleToken->create(42);
		$scrobbleToken->create(43);

		self::assertSame(0, $scrobbleToken->getUserId('43' . substr($token, 2)));
	}

	public function testMalformedTokenIsInvalid(): void
	{
		$scrobbleToken = $this->scrobbleToken();
		$scrobbleToken->create(42);

		self::assertSame(0, $scrobbleToken->getUserId(''));
		self::assertSame(0, $scrobbleToken->getUserId('42'));
		self::assertSame(0, $scrobbleToken->getUserId('0-' . str_repeat('0', 48)));
	}
}
