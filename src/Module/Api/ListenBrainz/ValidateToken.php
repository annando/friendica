<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\ListenBrainz;

/**
 * Checks a scrobble token, clients use this when the token is entered
 *
 * The messages aren't translated, since they are the fixed values of ListenBrainz.
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/core.html#get--1-validate-token
 */
class ValidateToken extends BaseListenBrainz
{
	protected function rawContent(array $request = []): never
	{
		// The query parameter is only used by older clients
		$token = $this->getToken() ?: (string) ($request['token'] ?? '');
		if ($token === '') {
			$this->error(400, $this->t('You need to provide an Authorization token.'));
		}

		$owner = $this->getOwner($token);
		if (empty($owner)) {
			$this->earlyJsonExit(['code' => 200, 'message' => 'Token invalid.', 'valid' => false]);
		}

		$this->earlyJsonExit(['code' => 200, 'message' => 'Token valid.', 'valid' => true, 'user_name' => $owner['nickname']]);
	}
}
