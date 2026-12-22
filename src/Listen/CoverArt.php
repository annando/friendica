<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

/**
 * Album cover at the Cover Art Archive
 *
 * Clients of the ListenBrainz API create the links to the covers from these ids.
 *
 * @see https://musicbrainz.org/doc/Cover_Art_Archive/API
 */
final readonly class CoverArt
{
	/** Start of the links to all covers at the Cover Art Archive */
	public const RELEASE_URL = 'https://coverartarchive.org/release/';

	/**
	 * @param string $releaseMbid MusicBrainz id of the release the cover belongs to
	 * @param int    $id          Id of the image at the Cover Art Archive
	 */
	public function __construct(
		public string $releaseMbid,
		public int $id,
	) {}

	/**
	 * @return ?self null when the link doesn't belong to a cover at the Cover Art Archive
	 */
	public static function fromUrl(?string $url): ?self
	{
		if (!preg_match('#^' . preg_quote(self::RELEASE_URL, '#') . '([0-9a-f-]{36})/(\d+)-500\.jpg$#', (string) $url, $matches)) {
			return null;
		}

		return new self($matches[1], (int) $matches[2]);
	}

	/**
	 * Link to the cover with a size of 500 pixels
	 */
	public function getUrl(): string
	{
		return self::RELEASE_URL . $this->releaseMbid . '/' . $this->id . '-500.jpg';
	}
}
