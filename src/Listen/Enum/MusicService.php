<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Enum;

/**
 * Music services a track can be listened to at
 */
enum MusicService: int
{
	case Spotify    = 1;
	case Deezer     = 2;
	case YouTube    = 3;
	case AppleMusic = 4;
	case Tidal      = 5;
	case SoundCloud = 6;
	case Bandcamp   = 7;
	case Audius     = 8;
	case Jamendo    = 9;

	/**
	 * Detect the music service of a track link
	 *
	 * @return ?self null when the link doesn't belong to a known music service
	 */
	public static function fromUrl(string $url): ?self
	{
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));

		return match (true) {
			$host === 'open.spotify.com'                                                               => self::Spotify,
			in_array($host, ['www.deezer.com', 'deezer.com'], true)                                    => self::Deezer,
			in_array($host, ['www.youtube.com', 'youtube.com', 'music.youtube.com', 'youtu.be'], true) => self::YouTube,
			in_array($host, ['music.apple.com', 'itunes.apple.com'], true)                             => self::AppleMusic,
			in_array($host, ['tidal.com', 'listen.tidal.com'], true)                                   => self::Tidal,
			in_array($host, ['soundcloud.com', 'www.soundcloud.com'], true)                            => self::SoundCloud,
			str_ends_with($host, '.bandcamp.com')                                                      => self::Bandcamp,
			$host === 'audius.co'                                                                      => self::Audius,
			in_array($host, ['www.jamendo.com', 'jamendo.com'], true)                                  => self::Jamendo,
			default                                                                                    => null,
		};
	}

	/**
	 * Id of the track at the music service, as it is contained in the link
	 *
	 * @return ?string null when the link doesn't contain an id
	 */
	public function getIdFromUrl(string $url): ?string
	{
		$path = (string) parse_url($url, PHP_URL_PATH);
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		$id = match ($this) {
			self::Spotify                                  => preg_match('#/track/([A-Za-z0-9]+)#', $path, $matches) ? $matches[1] : null,
			self::Deezer                                   => preg_match('#/track/(\d+)#', $path, $matches) ? $matches[1] : null,
			self::YouTube                                  => is_string($query['v'] ?? null) ? $query['v'] : (preg_match('#^/([\w-]{11})$#', $path, $matches) ? $matches[1] : null),
			self::AppleMusic                               => is_string($query['i'] ?? null) ? $query['i'] : (preg_match('#/song/(?:[^/]+/)?(\d+)#', $path, $matches) ? $matches[1] : null),
			self::Tidal, self::Jamendo                     => preg_match('#/track/(\d+)#', $path, $matches) ? $matches[1] : null,
			self::SoundCloud, self::Bandcamp, self::Audius => null,
		};

		return ($id === null) || ($id === '') ? null : $id;
	}

	/**
	 * Name of the music service, as it is displayed
	 */
	public function getName(): string
	{
		return match ($this) {
			self::Spotify    => 'Spotify',
			self::Deezer     => 'Deezer',
			self::YouTube    => 'YouTube',
			self::AppleMusic => 'Apple Music',
			self::Tidal      => 'Tidal',
			self::SoundCloud => 'SoundCloud',
			self::Bandcamp   => 'Bandcamp',
			self::Audius     => 'Audius',
			self::Jamendo    => 'Jamendo',
		};
	}
}
