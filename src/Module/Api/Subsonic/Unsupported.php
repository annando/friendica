<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

/**
 * Endpoints that aren't supported get a Subsonic error instead of the "not found" page, so that the clients can handle it
 */
class Unsupported extends BaseSubsonic
{
	protected function process(int $uid, array $request): array
	{
		$this->error($request, self::ERROR_GENERIC, $this->t('This method is not supported.'));
	}
}
