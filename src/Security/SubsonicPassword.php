<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Security;

use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Util\Strings;

/**
 * Separate password for the Subsonic API
 *
 * The token authentication of the Subsonic API needs the password in plain text on the server.
 * So a random password is generated that only grants access to the API, the account password is never accepted there.
 * Without such a password the API is disabled for the user.
 */
final readonly class SubsonicPassword
{
	public function __construct(private IManagePersonalConfigValues $pConfig) {}

	/**
	 * @return string Password, empty when the user hasn't created one
	 */
	public function get(int $uid): string
	{
		return (string) $this->pConfig->get($uid, 'subsonic', 'password', '');
	}

	/**
	 * Creates a new password, a previous one stops working
	 *
	 * @return string The new password
	 */
	public function generate(int $uid): string
	{
		$password = Strings::getRandomHex(32);
		$this->pConfig->set($uid, 'subsonic', 'password', $password);

		return $password;
	}

	public function delete(int $uid): void
	{
		$this->pConfig->delete($uid, 'subsonic', 'password');
	}

	/**
	 * @param int         $uid   User id
	 * @param string|null $plain Password in plain text ("p" parameter, already decoded)
	 * @param string|null $token Token ("t" parameter)
	 * @param string|null $salt  Salt of the token ("s" parameter)
	 */
	public function verify(int $uid, ?string $plain, ?string $token, ?string $salt): bool
	{
		return self::matches($this->get($uid), $plain, $token, $salt);
	}

	/**
	 * Checks the credentials against the password, either the plain text or the token, which is md5(password + salt)
	 *
	 * @param string      $password Stored password
	 * @param string|null $plain    Password in plain text
	 * @param string|null $token    Token
	 * @param string|null $salt     Salt of the token
	 */
	public static function matches(string $password, ?string $plain, ?string $token, ?string $salt): bool
	{
		if ($password === '') {
			return false;
		}

		if ($plain !== null) {
			return hash_equals($password, $plain);
		}

		if (($token === null) || ($salt === null) || ($salt === '')) {
			return false;
		}

		return hash_equals(md5($password . $salt), strtolower($token));
	}
}
