<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\Model\User;

/**
 * Clients use the roles to decide which functions they offer
 *
 * @see https://opensubsonic.github.io/docs/endpoints/getuser/
 */
class GetUser extends BaseSubsonic
{
	protected function process(int $uid, array $request): array
	{
		$user = User::getById($uid, ['nickname', 'email']);
		if (strcasecmp($this->getRequired($request, 'username'), (string) $user['nickname']) !== 0) {
			$this->error($request, self::ERROR_NOT_AUTHORIZED, $this->t('Only the own user can be requested.'));
		}

		return ['user' => [
			'username'            => $user['nickname'],
			'email'               => $user['email'],
			'scrobblingEnabled'   => true,
			'adminRole'           => false,
			'settingsRole'        => false,
			'downloadRole'        => true,
			'uploadRole'          => false,
			'playlistRole'        => false,
			'coverArtRole'        => true,
			'commentRole'         => false,
			'podcastRole'         => true,
			'streamRole'          => true,
			'jukeboxRole'         => false,
			'shareRole'           => false,
			'videoConversionRole' => false,
		]];
	}
}
