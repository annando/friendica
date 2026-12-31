<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Repository;

use Friendica\Database\Database;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Listen\CoverArt;
use Friendica\Listen\Enum\StatisticType;
use Friendica\Listen\TrackMetadata;
use Friendica\Util\DateTimeFormat;
use Psr\Clock\ClockInterface;

/**
 * Listen activities ("listen") and the tracks they refer to ("listen-track")
 *
 * A listen is identified by the uri-id of its activity. Listens of the same track share
 * one "listen-track" row, so that the tracks can later be normalised once per track.
 */
class Listen
{
	public function __construct(
		private readonly Database $database,
		private readonly DbaDefinition $definition,
		private readonly ClockInterface $clock,
	) {}

	/**
	 * Store a listen activity
	 *
	 * @param int           $uriId    Id of the item-uri table entry of the listen activity
	 * @param int           $authorId Public contact id (uid=0) of the listener
	 * @param TrackMetadata $track    Track data as received
	 * @param string        $created  Date when the track had been listened to
	 * @return bool false if the listen already existed or the track couldn't be stored
	 * @throws \Exception
	 */
	public function insert(int $uriId, int $authorId, TrackMetadata $track, string $created): bool
	{
		$trackId = $this->getTrackId($track);
		if ($trackId === 0) {
			return false;
		}

		return $this->database->insert('listen', [
			'uri-id'    => $uriId,
			'author-id' => $authorId,
			'track-id'  => $trackId,
			'created'   => $created,
			'received'  => $this->clock->now()->format(DateTimeFormat::MYSQL),
		], Database::INSERT_IGNORE);
	}

	/**
	 * @param int $authorId Public contact id (uid=0) of the listener
	 * @throws \Exception
	 */
	public function hasListens(int $authorId): bool
	{
		return $this->database->exists('listen', ['author-id' => $authorId]);
	}

	/**
	 * @param string $nickname Nickname of a local user
	 * @throws \Exception
	 */
	public function hasListensOfUser(string $nickname): bool
	{
		return $this->database->exists('listen', ["`author-id` IN (SELECT `pid` FROM `account-user-view` WHERE `self` AND `nick` = ?)", $nickname]);
	}

	/**
	 * Tracks a contact listened to, newest first
	 *
	 * @param int $authorId Public contact id (uid=0) of the listener
	 * @param int $start    Number of listens to skip
	 * @param int $limit    Maximum number of listens
	 * @return array<int, array{artist: string, title: string, album: ?string, length: ?int, created: string, track-id: ?int, album-image: bool}>
	 *               "track-id" is the id of the found track, "album-image" tells if it has a cover
	 * @throws \Exception
	 */
	public function getRecent(int $authorId, int $start, int $limit): array
	{
		$listens = $this->database->p(
			"SELECT `listen-track`.`artist`, `listen-track`.`title`, `listen-track`.`album`, `listen-track`.`length`, `listen`.`created`,
					`track`.`id` AS `track-id`, `track`.`album-image` IS NOT NULL AS `album-image`
				FROM `listen` INNER JOIN `listen-track` ON `listen-track`.`id` = `listen`.`track-id`
				LEFT JOIN `track` ON `track`.`id` = `listen-track`.`track-id`
				WHERE `listen`.`author-id` = ? ORDER BY `listen`.`created` DESC LIMIT ? OFFSET ?",
			$authorId,
			$limit,
			$start,
		);

		$tracks = [];
		while ($listen = $this->database->fetch($listens)) {
			$tracks[] = [
				'artist'      => $listen['artist'],
				'title'       => $listen['title'],
				'album'       => $listen['album'],
				'length'      => isset($listen['length']) ? (int) $listen['length'] : null,
				'created'     => $listen['created'],
				'track-id'    => isset($listen['track-id']) ? (int) $listen['track-id'] : null,
				'album-image' => (bool) $listen['album-image'],
			];
		}
		$this->database->close($listens);

		return $tracks;
	}

	/**
	 * Listens of a contact in a time span, newest first
	 *
	 * Without an upper limit, the listens right after the lower limit are returned.
	 *
	 * @param int         $authorId Public contact id (uid=0) of the listener
	 * @param string|null $before   Only listens before this date
	 * @param string|null $after    Only listens after this date
	 * @param int         $limit    Maximum number of listens
	 * @return array<int, array{artist: string, title: string, album: ?string, length: ?int, musicbrainz-id: ?string, hash: string, album-image: ?string, created: string, received: string}>
	 * @throws \Exception
	 */
	public function getListens(int $authorId, ?string $before, ?string $after, int $limit): array
	{
		$condition = "`listen`.`author-id` = ?";
		$params    = [$authorId];
		if ($before !== null) {
			$condition .= " AND `listen`.`created` < ?";
			$params[] = $before;
		}
		if ($after !== null) {
			$condition .= " AND `listen`.`created` > ?";
			$params[] = $after;
		}
		$params[] = $limit;

		$ascending = ($before === null) && ($after !== null);

		$listens = $this->database->p(
			"SELECT `listen-track`.`artist`, `listen-track`.`title`, `listen-track`.`album`, `listen-track`.`length`, `listen-track`.`musicbrainz-id`, `listen-track`.`hash`, `listen`.`created`, `listen`.`received`, `track`.`album-image`
				FROM `listen` INNER JOIN `listen-track` ON `listen-track`.`id` = `listen`.`track-id`
				LEFT JOIN `track` ON `track`.`id` = `listen-track`.`track-id`
				WHERE " . $condition . " ORDER BY `listen`.`created` " . ($ascending ? "ASC" : "DESC") . " LIMIT ?",
			$params,
		);

		$tracks = [];
		while ($listen = $this->database->fetch($listens)) {
			$tracks[] = [
				'artist'         => $listen['artist'],
				'title'          => $listen['title'],
				'album'          => $listen['album'],
				'length'         => isset($listen['length']) ? (int) $listen['length'] : null,
				'musicbrainz-id' => $listen['musicbrainz-id'],
				'hash'           => $listen['hash'],
				'album-image'    => $listen['album-image'],
				'created'        => $listen['created'],
				'received'       => $listen['received'],
			];
		}
		$this->database->close($listens);

		return $ascending ? array_reverse($tracks) : $tracks;
	}

	/**
	 * @param string $hash Hash of the track, see TrackMetadata::hash()
	 * @return ?string Link to the album cover, null when the track hasn't been listened to before or hasn't been found yet
	 * @throws \Exception
	 */
	public function getAlbumImage(string $hash): ?string
	{
		$track = $this->database->fetchFirst("SELECT `track`.`album-image` FROM `listen-track` INNER JOIN `track` ON `track`.`id` = `listen-track`.`track-id` WHERE `listen-track`.`hash` = ?", $hash);

		return $track['album-image'] ?? null;
	}

	/**
	 * @param int $authorId Public contact id (uid=0) of the listener
	 * @throws \Exception
	 */
	public function countListens(int $authorId): int
	{
		return $this->database->count('listen', ['author-id' => $authorId]);
	}

	/**
	 * @param int $authorId Public contact id (uid=0) of the listener
	 * @return array{oldest: ?string, latest: ?string} Dates of the oldest and the latest listen
	 * @throws \Exception
	 */
	public function getTimespan(int $authorId): array
	{
		$listens = $this->database->fetchFirst("SELECT MIN(`created`) AS `oldest`, MAX(`created`) AS `latest` FROM `listen` WHERE `author-id` = ?", $authorId);

		return ['oldest' => $listens['oldest'] ?? null, 'latest' => $listens['latest'] ?? null];
	}

	/**
	 * Most played artists, releases or recordings of a contact in a time span
	 *
	 * The tracks of an entry can have different covers, then one of the Cover Art Archive is taken.
	 *
	 * @param int           $authorId Public contact id (uid=0) of the listener
	 * @param StatisticType $type     Grouping of the listens
	 * @param string        $from     Start date of the time span
	 * @param string        $to       End date of the time span, not included
	 * @param int           $start    Number of entries to skip
	 * @param int           $limit    Maximum number of entries
	 * @return array<int, array{artist: string, title: ?string, album: ?string, album-image: ?string, count: int}>
	 * @throws \Exception
	 */
	public function getTop(int $authorId, StatisticType $type, string $from, string $to, int $start, int $limit): array
	{
		$fields  = $this->getStatisticFields($type);
		$entries = $this->database->p(
			"SELECT " . implode(', ', $fields) . ", COUNT(*) AS `count`, MAX(IF(`track`.`album-image` LIKE ?, `track`.`album-image`, NULL)) AS `album-image`
				FROM `listen` INNER JOIN `listen-track` ON `listen-track`.`id` = `listen`.`track-id`
				LEFT JOIN `track` ON `track`.`id` = `listen-track`.`track-id`
				WHERE " . $this->getStatisticCondition($type) . "
				GROUP BY " . implode(', ', $fields) . " ORDER BY `count` DESC, " . implode(', ', $fields) . " LIMIT ? OFFSET ?",
			CoverArt::RELEASE_URL . '%',
			$authorId,
			$from,
			$to,
			$limit,
			$start,
		);

		$top = [];
		while ($entry = $this->database->fetch($entries)) {
			$top[] = [
				'artist'      => $entry['artist'],
				'title'       => $entry['title'] ?? null,
				'album'       => $entry['album'] ?? null,
				'album-image' => $entry['album-image'],
				'count'       => (int) $entry['count'],
			];
		}
		$this->database->close($entries);

		return $top;
	}

	/**
	 * Number of different artists, releases or recordings of a contact in a time span
	 *
	 * @param int           $authorId Public contact id (uid=0) of the listener
	 * @param StatisticType $type     Grouping of the listens
	 * @param string        $from     Start date of the time span
	 * @param string        $to       End date of the time span, not included
	 * @throws \Exception
	 */
	public function countTop(int $authorId, StatisticType $type, string $from, string $to): int
	{
		$count = $this->database->fetchFirst(
			"SELECT COUNT(*) AS `count` FROM (SELECT 1
				FROM `listen` INNER JOIN `listen-track` ON `listen-track`.`id` = `listen`.`track-id`
				WHERE " . $this->getStatisticCondition($type) . "
				GROUP BY " . implode(', ', $this->getStatisticFields($type)) . ") AS `entries`",
			$authorId,
			$from,
			$to,
		);

		return (int) ($count['count'] ?? 0);
	}

	/**
	 * @return string[]
	 */
	private function getStatisticFields(StatisticType $type): array
	{
		return match ($type) {
			StatisticType::Artists    => ["`listen-track`.`artist`"],
			StatisticType::Releases   => ["`listen-track`.`artist`", "`listen-track`.`album`"],
			StatisticType::Recordings => ["`listen-track`.`artist`", "`listen-track`.`title`"],
		};
	}

	private function getStatisticCondition(StatisticType $type): string
	{
		$condition = "`listen`.`author-id` = ? AND `listen`.`created` >= ? AND `listen`.`created` < ?";
		if ($type === StatisticType::Releases) {
			$condition .= " AND `listen-track`.`album` != ''";
		}

		return $condition;
	}

	/**
	 * Fetch the id of the track, the track is created when it doesn't exist
	 *
	 * @return int Id of the listen-track table entry, 0 on failure
	 * @throws \Exception
	 */
	private function getTrackId(TrackMetadata $track): int
	{
		$hash = $track->hash();

		$fields = $this->definition->truncateFieldsForTable('listen-track', [
			'hash'           => $hash,
			'artist'         => $track->artist,
			'title'          => $track->title,
			'album'          => $track->album,
			'length'         => $track->length,
			'musicbrainz-id' => $track->musicbrainzId,
			'created'        => $this->clock->now()->format(DateTimeFormat::MYSQL),
		]);

		$this->database->insert('listen-track', $fields, Database::INSERT_IGNORE);

		$row = $this->database->selectFirst('listen-track', ['id', 'musicbrainz-id'], ['hash' => $hash]);
		if (empty($row['id'])) {
			return 0;
		}

		// The track could have been stored before by a source that doesn't provide the MusicBrainz id
		if (($track->musicbrainzId !== null) && ($row['musicbrainz-id'] === null)) {
			$this->database->update('listen-track', ['musicbrainz-id' => $track->musicbrainzId], ['id' => $row['id'], 'musicbrainz-id' => null]);
		}

		return (int) $row['id'];
	}
}
