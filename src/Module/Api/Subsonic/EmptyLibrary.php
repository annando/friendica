<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

/**
 * Endpoints of the music library. There is no library, but clients call them on startup.
 */
class EmptyLibrary extends BaseSubsonic
{
	private const RESPONSES = [
		'getMusicFolders'          => ['musicFolders' => []],
		'getIndexes'               => ['indexes' => ['lastModified' => 0, 'ignoredArticles' => '']],
		'getArtists'               => ['artists' => ['ignoredArticles' => '']],
		'getAlbumList'             => ['albumList' => []],
		'getAlbumList2'            => ['albumList2' => []],
		'getPlaylists'             => ['playlists' => []],
		'getStarred'               => ['starred' => []],
		'getStarred2'              => ['starred2' => []],
		'search2'                  => ['searchResult2' => []],
		'search3'                  => ['searchResult3' => []],
		'getGenres'                => ['genres' => []],
		'getRandomSongs'           => ['randomSongs' => []],
		'getInternetRadioStations' => ['internetRadioStations' => []],
		'getNowPlaying'            => ['nowPlaying' => []],
		'getScanStatus'            => ['scanStatus' => ['scanning' => false, 'count' => 0]],
		'getPlayQueue'             => [],
		'getShares'                => ['shares' => []],
		'getSimilarSongs'          => ['similarSongs' => []],
		'getSimilarSongs2'         => ['similarSongs2' => []],
		'getSongsByGenre'          => ['songsByGenre' => []],
		'getTopSongs'              => ['topSongs' => []],
		'getVideos'                => ['videos' => []],
		'startScan'                => ['scanStatus' => ['scanning' => false, 'count' => 0]],
	];

	protected function process(int $uid, array $request): array
	{
		return self::RESPONSES[$this->parameters['method'] ?? ''] ?? [];
	}

	/**
	 * @return string[] Names of the endpoints, for the routing
	 */
	public static function getMethods(): array
	{
		return array_keys(self::RESPONSES);
	}
}
