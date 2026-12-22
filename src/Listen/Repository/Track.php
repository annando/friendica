<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Repository;

use Friendica\Database\Database;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Listen\ResolvedTrack;
use Friendica\Listen\TrackMetadata;
use Friendica\Util\DateTimeFormat;
use Psr\Clock\ClockInterface;

/**
 * Tracks as they are provided by the music services ("track") and their assignment to the received tracks ("listen-track")
 */
class Track
{
	/**
	 * After this number of unsuccessful attempts a received track isn't searched anymore.
	 * The waiting time is doubled after every attempt, starting with one day.
	 */
	public const MAX_RESOLVE_ATTEMPTS = 5;

	public function __construct(
		private readonly Database $database,
		private readonly DbaDefinition $definition,
		private readonly ClockInterface $clock,
	) {}

	/**
	 * Received tracks that haven't been found at the music services yet and that are due for the next attempt
	 *
	 * The newest tracks come first, so that they don't have to wait for the tracks of an import.
	 *
	 * @param int $limit Maximum number of tracks
	 * @return array<int, TrackMetadata> Track data, indexed by the id of the listen-track table entry
	 * @throws \Exception
	 */
	public function getUnresolved(int $limit): array
	{
		$rows = $this->database->select(
			'listen-track',
			['id', 'artist', 'title', 'album', 'length', 'musicbrainz-id'],
			["`track-id` IS NULL AND `resolve-attempts` < ? AND (`next-resolve` IS NULL OR `next-resolve` <= ?)", self::MAX_RESOLVE_ATTEMPTS, $this->now()],
			['order' => ['id' => true], 'limit' => $limit],
		);

		$tracks = [];
		while ($row = $this->database->fetch($rows)) {
			$tracks[(int) $row['id']] = new TrackMetadata(
				$row['artist'],
				$row['title'],
				$row['album'],
				isset($row['length']) ? (int) $row['length'] : null,
				$row['musicbrainz-id'],
			);
		}
		$this->database->close($rows);

		return $tracks;
	}

	/**
	 * Store the track, an existing entry of the same track at the same music service is updated
	 *
	 * @return int Id of the track table entry, 0 on failure
	 * @throws \Exception
	 */
	public function store(ResolvedTrack $track): int
	{
		$now = $this->now();

		$fields = $this->definition->truncateFieldsForTable('track', [
			'source'         => $track->source->value,
			'source-id'      => $track->sourceId,
			'artist'         => $track->artist,
			'title'          => $track->title,
			'album'          => $track->album,
			'length'         => $track->length,
			'isrc'           => $track->isrc,
			'musicbrainz-id' => $track->musicbrainzId,
			'url'            => $track->url,
			'album-image'    => $track->albumImage,
			'release-date'   => $track->releaseDate,
			'explicit'       => $track->explicit,
			'updated'        => $now,
		]);

		$condition = ['source' => $fields['source'], 'source-id' => $fields['source-id']];
		if (!$this->database->insert('track', array_merge($fields, ['created' => $now]), Database::INSERT_IGNORE) || ($this->database->affectedRows() === 0)) {
			$this->database->update('track', $fields, $condition);
		}

		$row = $this->database->selectFirst('track', ['id'], $condition);
		if (empty($row['id'])) {
			return 0;
		}

		return (int) $row['id'];
	}

	/**
	 * @param int $listenTrackId Id of the listen-track table entry
	 * @param int $trackId       Id of the track table entry
	 * @throws \Exception
	 */
	public function assign(int $listenTrackId, int $trackId): void
	{
		$this->database->update('listen-track', ['track-id' => $trackId, 'next-resolve' => null], ['id' => $listenTrackId]);
	}

	/**
	 * Count an unsuccessful attempt and postpone the next one
	 *
	 * @param int $listenTrackId Id of the listen-track table entry
	 * @throws \Exception
	 */
	public function postpone(int $listenTrackId): void
	{
		// "next-resolve" is set first, since it has to be calculated with the previous number of attempts
		$this->database->e(
			"UPDATE `listen-track` SET `next-resolve` = ? + INTERVAL (1 << `resolve-attempts`) DAY, `resolve-attempts` = `resolve-attempts` + 1 WHERE `id` = ?",
			$this->now(),
			$listenTrackId,
		);
	}

	private function now(): string
	{
		return $this->clock->now()->format(DateTimeFormat::MYSQL);
	}
}
