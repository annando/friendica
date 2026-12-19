<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content;

use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Util\DateTimeFormat;

/**
 * Playback positions of podcast episodes, so that apps can continue an episode where it was stopped
 *
 * Only the most recent bookmarks are kept, they are stored in a single personal config value.
 */
final readonly class PodcastBookmarks
{
	public const LIMIT = 100;

	public function __construct(private IManagePersonalConfigValues $pConfig) {}

	/**
	 * @return array<int, array{position: int, comment: string, created: string, changed: string}> Bookmarks keyed by the uri-id, the newest first
	 */
	public function get(int $uid): array
	{
		$bookmarks = $this->pConfig->get($uid, 'subsonic', 'bookmarks', []);

		return is_array($bookmarks) ? $bookmarks : [];
	}

	/**
	 * @param int    $uid      User id
	 * @param int    $uriId    Uri-id of the episode
	 * @param int    $position Position in milliseconds
	 * @param string $comment  Comment of the app
	 */
	public function set(int $uid, int $uriId, int $position, string $comment): void
	{
		$bookmarks = $this->get($uid);
		$now       = DateTimeFormat::utcNow(DateTimeFormat::ATOM);

		$bookmark = [
			'position' => $position,
			'comment'  => $comment,
			'created'  => $bookmarks[$uriId]['created'] ?? $now,
			'changed'  => $now,
		];
		unset($bookmarks[$uriId]);

		$this->pConfig->set($uid, 'subsonic', 'bookmarks', array_slice([$uriId => $bookmark] + $bookmarks, 0, self::LIMIT, true));
	}

	public function delete(int $uid, int $uriId): void
	{
		$bookmarks = $this->get($uid);
		if (!isset($bookmarks[$uriId])) {
			return;
		}

		unset($bookmarks[$uriId]);
		$this->pConfig->set($uid, 'subsonic', 'bookmarks', $bookmarks);
	}
}
