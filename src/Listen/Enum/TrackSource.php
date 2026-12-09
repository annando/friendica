<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Enum;

/**
 * Music service the data of a track is from
 */
enum TrackSource: int
{
	case MusicBrainz = 1;
	case Deezer      = 2;
	case ITunes      = 3;
	case Audius      = 4;
	case Jamendo     = 5;
	case YouTube     = 6;
}
