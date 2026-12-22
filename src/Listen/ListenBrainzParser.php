<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

use Friendica\Core\L10n;
use Friendica\Listen\Enum\ListenType;
use InvalidArgumentException;

/**
 * Reads the listens out of a submission to the ListenBrainz API
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/json.html
 */
final readonly class ListenBrainzParser
{
	/** Maximum number of listens in one submission, like at ListenBrainz */
	public const MAX_LISTENS = 1000;

	/** ListenBrainz refuses listens before 2002-10-01 */
	private const MINIMUM_TIMESTAMP = 1033430400;

	/** Maximum length of a track in milliseconds that ListenBrainz accepts (24 days) */
	private const MAX_LENGTH = 2073600000;

	public function __construct(
		private L10n $l10n,
	) {}

	/**
	 * @param ListenType $type    Value of "listen_type"
	 * @param mixed      $payload Value of "payload"
	 * @param int        $now     Current Unix timestamp, listens from the future get this timestamp
	 * @return Scrobble[]
	 * @throws InvalidArgumentException with a message for the client when the submission is invalid
	 */
	public function parse(ListenType $type, mixed $payload, int $now): array
	{
		if (!is_array($payload) || empty($payload) || !array_is_list($payload)) {
			throw new InvalidArgumentException($this->l10n->t('The payload has to be a list of listens.'));
		}

		if (($type !== ListenType::Import) && (count($payload) !== 1)) {
			throw new InvalidArgumentException($this->l10n->t('A listen of the type "%s" has to contain exactly one track.', $type->value));
		}

		if (count($payload) > self::MAX_LISTENS) {
			throw new InvalidArgumentException($this->l10n->t('Up to %d listens can be submitted at once.', self::MAX_LISTENS));
		}

		$scrobbles = [];
		foreach ($payload as $listen) {
			$track = is_array($listen) ? $this->getTrack($listen['track_metadata'] ?? null) : null;
			if ($track === null) {
				throw new InvalidArgumentException($this->l10n->t('Every listen needs an artist and a track name.'));
			}

			$listenedAt = $type === ListenType::PlayingNow ? $now : $this->getTimestamp($listen['listened_at'] ?? null);
			if ($listenedAt === null) {
				throw new InvalidArgumentException($this->l10n->t('Every listen needs a valid "listened_at" timestamp.'));
			}

			$scrobbles[] = new Scrobble($track, min($listenedAt, $now));
		}

		return $scrobbles;
	}

	private function getTrack(mixed $metadata): ?TrackMetadata
	{
		if (!is_array($metadata)) {
			return null;
		}

		$artist = $this->getString($metadata, 'artist_name');
		$title  = $this->getString($metadata, 'track_name');
		if (($artist === '') || ($title === '')) {
			return null;
		}

		$album = $this->getString($metadata, 'release_name');
		$info  = is_array($metadata['additional_info'] ?? null) ? $metadata['additional_info'] : [];
		$mbid  = strtolower($this->getString($info, 'recording_mbid'));

		if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $mbid)) {
			$mbid = '';
		}

		return new TrackMetadata($artist, $title, $album !== '' ? $album : null, $this->getLength($info), $mbid !== '' ? $mbid : null);
	}

	/**
	 * Clients send either "duration_ms" or "duration" in seconds
	 *
	 * @return ?int Length in milliseconds
	 */
	private function getLength(array $info): ?int
	{
		if (is_int($info['duration_ms'] ?? null)) {
			$length = $info['duration_ms'];
		} elseif (is_int($info['duration'] ?? null) && ($info['duration'] <= self::MAX_LENGTH / 1000)) {
			$length = $info['duration'] * 1000;
		} else {
			return null;
		}

		return ($length > 0) && ($length <= self::MAX_LENGTH) ? $length : null;
	}

	private function getTimestamp(mixed $value): ?int
	{
		if (!is_int($value) || ($value < self::MINIMUM_TIMESTAMP)) {
			return null;
		}

		return $value;
	}

	private function getString(array $data, string $key): string
	{
		return is_string($data[$key] ?? null) ? trim($data[$key]) : '';
	}
}
