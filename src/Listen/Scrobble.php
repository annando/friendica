<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

/**
 * A listen of a local user as it is submitted by a scrobbler client
 */
final readonly class Scrobble
{
	/**
	 * @param TrackMetadata $track      Track that had been listened to
	 * @param int           $listenedAt Unix timestamp of the start of the playback
	 */
	public function __construct(
		public TrackMetadata $track,
		public int $listenedAt,
	) {}
}
