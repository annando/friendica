<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

/**
 * @see https://opensubsonic.github.io/docs/endpoints/getopensubsonicextensions/
 */
class GetOpenSubsonicExtensions extends BaseSubsonic
{
	protected const PUBLIC = true;

	protected function process(int $uid, array $request): array
	{
		return ['openSubsonicExtensions' => [
			['name' => 'formPost', 'versions' => [1]],
			['name' => 'getPodcastEpisode', 'versions' => [1]],
		]];
	}
}
