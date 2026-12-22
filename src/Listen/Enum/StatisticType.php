<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Enum;

/**
 * Grouping of the listens in the statistics of the ListenBrainz API
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/statistics.html
 */
enum StatisticType: string
{
	case Artists    = 'artists';
	case Releases   = 'releases';
	case Recordings = 'recordings';
}
