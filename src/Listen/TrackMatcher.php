<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

/**
 * Decides whether a track found at a music service is the track that had been listened to
 */
final readonly class TrackMatcher
{
	/**
	 * The length of the same track differs between the music services
	 */
	private const LENGTH_TOLERANCE = 10000;

	/**
	 * @param TrackMetadata $listened Track as received in the listen activity
	 * @param string        $artist   Artist at the music service
	 * @param string        $title    Title at the music service
	 * @param ?int          $length   Length in milliseconds at the music service
	 * @param bool          $strict   true: the titles have to be equal, false: versions like "(Remastered)" are ignored
	 */
	public function matches(TrackMetadata $listened, string $artist, string $title, ?int $length, bool $strict): bool
	{
		if (($listened->length !== null) && ($length !== null) && (abs($listened->length - $length) > self::LENGTH_TOLERANCE)) {
			return false;
		}

		if (!$this->artistMatches($listened->artist, $artist)) {
			return false;
		}

		$title = $this->removeArtist($artist, $title);

		if ($strict) {
			return $this->normalise($listened->title) === $this->normalise($title);
		}

		return $this->normalise($this->removeVersion($listened->title)) === $this->normalise($this->removeVersion($title));
	}

	/**
	 * @return bool true if the album names are equal, ignoring case and punctuation
	 */
	public function albumMatches(?string $listened, string $album): bool
	{
		return ($listened !== null) && ($this->normalise($listened) !== '') && ($this->normalise($listened) === $this->normalise($album));
	}

	/**
	 * Additional artists like "feat. …" are only listed by some sources, so one name only has to start with the other
	 */
	private function artistMatches(string $listened, string $artist): bool
	{
		$listened = $this->normalise($listened);
		$artist   = $this->normalise($artist);

		if (($listened === '') || ($artist === '')) {
			return false;
		}

		return str_starts_with($listened, $artist) || str_starts_with($artist, $listened);
	}

	/**
	 * Remove the artist from titles like "Artist - Title", as they are common at platforms where the artists upload their tracks
	 */
	public function removeArtist(string $artist, string $title): string
	{
		if (preg_match('/^(.+?)\s+[-–]\s+(.+)$/u', $title, $matches) && ($this->normalise($matches[1]) === $this->normalise($artist))) {
			return $matches[2];
		}
		return $title;
	}

	/**
	 * Remove version information like "(Remastered 2017)", "[Live]" or "- Radio Edit"
	 */
	private function removeVersion(string $title): string
	{
		return trim((string) preg_replace(['/\s*[(\[][^)\]]*[)\]]/u', '/\s+-\s+.*$/u'], '', $title));
	}

	/**
	 * Lower case, "&" as "and", without any characters except letters and digits
	 */
	private function normalise(string $text): string
	{
		return (string) preg_replace('/[^\p{L}\p{N}]/u', '', str_replace('&', 'and', mb_strtolower($text)));
	}
}
