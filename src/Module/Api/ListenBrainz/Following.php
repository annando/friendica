<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\ListenBrainz;

/**
 * Users that a user follows at ListenBrainz, Friendica doesn't have this, so the list is always empty
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/social.html#get--1-user-(user_name)-following
 */
class Following extends BaseListenBrainz
{
	protected function rawContent(array $request = []): never
	{
		$owner = $this->getUser();

		$this->earlyJsonExit(['following' => [], 'user' => $owner['nickname']]);
	}
}
