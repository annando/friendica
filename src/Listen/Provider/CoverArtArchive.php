<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Provider;

use Friendica\Listen\CoverArt;
use Friendica\Listen\Exception\ServiceUnavailableException;

/**
 * Album covers of the MusicBrainz releases
 *
 * @see https://musicbrainz.org/doc/Cover_Art_Archive/API
 */
final readonly class CoverArtArchive
{
	private const API = 'https://coverartarchive.org/release-group/';

	public function __construct(private JsonClient $client) {}

	/**
	 * @param string $releaseGroupId MusicBrainz id of the release group, it contains all editions of an album
	 * @return ?CoverArt null when there is no front cover
	 * @throws ServiceUnavailableException
	 */
	public function getFrontCover(string $releaseGroupId): ?CoverArt
	{
		$covers = $this->client->get(self::API . rawurlencode($releaseGroupId));
		if (!is_string($covers['release'] ?? null) || !preg_match('#/release/([0-9a-f-]{36})$#', $covers['release'], $matches)) {
			return null;
		}

		foreach ($covers['images'] ?? [] as $image) {
			if (!empty($image['front']) && is_numeric($image['id'] ?? null)) {
				return new CoverArt($matches[1], (int) $image['id']);
			}
		}

		return null;
	}
}
