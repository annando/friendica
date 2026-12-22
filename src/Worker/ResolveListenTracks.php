<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Worker;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Listen\TrackResolver;

/**
 * Search the received tracks of listen activities at the music services
 */
final readonly class ResolveListenTracks
{
	/**
	 * Requests to MusicBrainz are made every two seconds and a track needs up to three requests there,
	 * more when it is busy, so a batch takes a few minutes.
	 */
	private const BATCH_SIZE = 20;

	public function __construct(
		private TrackResolver $resolver,
		private IManageConfigValues $config,
	) {}

	public function execute(): void
	{
		if (!$this->config->get('system', 'listen_track_lookup')) {
			return;
		}

		$this->resolver->resolveUnresolved(self::BATCH_SIZE);
	}
}
