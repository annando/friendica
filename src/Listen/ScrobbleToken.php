<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Util\Strings;

/**
 * Tokens with which scrobbler clients submit the listens of a user
 *
 * The token starts with the user id, so that it can be checked without searching through the personal configuration of all users.
 * It only allows the submission of listens, so it is independent of the OAuth tokens.
 */
final readonly class ScrobbleToken
{
	public function __construct(
		private IManagePersonalConfigValues $pConfig,
	) {}

	/**
	 * Creates a new token, a previous token becomes invalid
	 */
	public function create(int $uid): string
	{
		$token = $uid . '-' . Strings::getRandomHex(48);
		$this->pConfig->set($uid, 'listen', 'token', $token);

		return $token;
	}

	public function get(int $uid): ?string
	{
		$token = $this->pConfig->get($uid, 'listen', 'token');

		return is_string($token) && ($token !== '') ? $token : null;
	}

	public function remove(int $uid): void
	{
		$this->pConfig->delete($uid, 'listen', 'token');
	}

	/**
	 * @return int User id of the token, 0 if the token is invalid
	 */
	public function getUserId(string $token): int
	{
		if (!preg_match('/^([1-9]\d*)-[0-9a-f]{48}$/', $token, $matches)) {
			return 0;
		}

		$uid    = (int) $matches[1];
		$stored = $this->get($uid);

		return ($stored !== null) && hash_equals($stored, $token) ? $uid : 0;
	}
}
