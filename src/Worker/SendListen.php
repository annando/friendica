<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Worker;

use Friendica\Core\Worker;
use Friendica\Model\User;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Util\HTTPSignature;
use Friendica\Util\LDSignature;

/**
 * Send a listen activity of a local user to an inbox
 */
class SendListen
{
	/**
	 * @param integer $uid      Id of the listener
	 * @param string  $inbox    Target inbox
	 * @param array   $activity Unsigned listen activity
	 */
	public static function execute(int $uid, string $inbox, array $activity): void
	{
		if (Transmitter::archivedInbox($inbox)) {
			return;
		}

		$owner = User::getOwnerDataById($uid);
		if (empty($owner)) {
			return;
		}

		if (!HTTPSignature::transmit(LDSignature::sign($activity, $owner), $inbox, $owner)) {
			Worker::defer();
		}
	}
}
