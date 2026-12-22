<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Enum;

/**
 * Type of a submission to the ListenBrainz API, the value of "listen_type"
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/core.html#post--1-submit-listens
 */
enum ListenType: string
{
	/** A single track that has just been listened to */
	case Single = 'single';
	/** The track that is currently playing, it is only kept until the track should have ended */
	case PlayingNow = 'playing_now';
	/** Previously listened tracks, like from the listening history of another service */
	case Import = 'import';
}
