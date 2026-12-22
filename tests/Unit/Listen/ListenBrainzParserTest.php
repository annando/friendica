<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Core\L10n;
use Friendica\Listen\Enum\ListenType;
use Friendica\Listen\ListenBrainzParser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListenBrainzParserTest extends TestCase
{
	private const NOW = 1766397600;

	private function parser(): ListenBrainzParser
	{
		$l10n = $this->createStub(L10n::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ListenBrainzParser($l10n);
	}

	/**
	 * Listen like Pano Scrobbler submits it
	 */
	private function listen(array $metadata = [], array $info = [], ?int $listenedAt = 1766397000): array
	{
		$listen = ['track_metadata' => array_merge([
			'artist_name'     => 'Rose Gray',
			'track_name'      => 'Blink Twice',
			'release_name'    => 'Louder, Please',
			'additional_info' => array_merge([
				'duration_ms'       => 200248,
				'recording_mbid'    => '0F9FA2D8-1C5F-4A3E-9D55-6A1B9C3F6D2E',
				'submission_client' => 'Pano Scrobbler',
			], $info),
		], $metadata)];

		if ($listenedAt !== null) {
			$listen['listened_at'] = $listenedAt;
		}

		return $listen;
	}

	public function testSingleListenIsParsed(): void
	{
		$scrobbles = $this->parser()->parse(ListenType::Single, [$this->listen()], self::NOW);

		self::assertCount(1, $scrobbles);
		self::assertSame(1766397000, $scrobbles[0]->listenedAt);
		self::assertSame('Rose Gray', $scrobbles[0]->track->artist);
		self::assertSame('Blink Twice', $scrobbles[0]->track->title);
		self::assertSame('Louder, Please', $scrobbles[0]->track->album);
		self::assertSame(200248, $scrobbles[0]->track->length);
		self::assertSame('0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e', $scrobbles[0]->track->musicbrainzId);
	}

	public function testOptionalFieldsCanBeMissing(): void
	{
		$listen = $this->listen();
		unset($listen['track_metadata']['release_name'], $listen['track_metadata']['additional_info']);

		$track = $this->parser()->parse(ListenType::Single, [$listen], self::NOW)[0]->track;

		self::assertNull($track->album);
		self::assertNull($track->length);
		self::assertNull($track->musicbrainzId);
	}

	public static function dataLength(): array
	{
		return [
			'milliseconds'           => [['duration_ms' => 200248], 200248],
			'seconds'                => [['duration_ms' => null, 'duration' => 200], 200000],
			'milliseconds preferred' => [['duration_ms' => 200248, 'duration' => 100], 200248],
			'zero'                   => [['duration_ms' => 0], null],
			'negative'               => [['duration_ms' => -1], null],
			'string'                 => [['duration_ms' => '200248'], null],
			'too long'               => [['duration_ms' => null, 'duration' => PHP_INT_MAX], null],
		];
	}

	#[DataProvider('dataLength')]
	public function testLength(array $info, ?int $length): void
	{
		self::assertSame($length, $this->parser()->parse(ListenType::Single, [$this->listen([], $info)], self::NOW)[0]->track->length);
	}

	public function testInvalidMusicBrainzIdIsIgnored(): void
	{
		self::assertNull($this->parser()->parse(ListenType::Single, [$this->listen([], ['recording_mbid' => 'not-an-id'])], self::NOW)[0]->track->musicbrainzId);
	}

	public function testListenFromTheFutureGetsTheCurrentTime(): void
	{
		self::assertSame(self::NOW, $this->parser()->parse(ListenType::Single, [$this->listen([], [], self::NOW + 3600)], self::NOW)[0]->listenedAt);
	}

	public function testPlayingNowNeedsNoTimestamp(): void
	{
		self::assertSame(self::NOW, $this->parser()->parse(ListenType::PlayingNow, [$this->listen([], [], null)], self::NOW)[0]->listenedAt);
	}

	public function testImportWithSeveralListensIsParsed(): void
	{
		self::assertCount(3, $this->parser()->parse(ListenType::Import, [$this->listen(), $this->listen(), $this->listen()], self::NOW));
	}

	public static function dataInvalidSubmission(): array
	{
		$listen = ['track_metadata' => ['artist_name' => 'Rose Gray', 'track_name' => 'Blink Twice'], 'listened_at' => 1766397000];

		return [
			'no payload'          => [ListenType::Single, null],
			'empty payload'       => [ListenType::Import, []],
			'payload no list'     => [ListenType::Single, ['listen' => $listen]],
			'two single listens'  => [ListenType::Single, [$listen, $listen]],
			'two playing now'     => [ListenType::PlayingNow, [$listen, $listen]],
			'too many listens'    => [ListenType::Import, array_fill(0, ListenBrainzParser::MAX_LISTENS + 1, $listen)],
			'no metadata'         => [ListenType::Single, [['listened_at' => 1766397000]]],
			'no artist'           => [ListenType::Single, [['track_metadata' => ['track_name' => 'Blink Twice'], 'listened_at' => 1766397000]]],
			'empty title'         => [ListenType::Single, [['track_metadata' => ['artist_name' => 'Rose Gray', 'track_name' => ' '], 'listened_at' => 1766397000]]],
			'artist no string'    => [ListenType::Single, [['track_metadata' => ['artist_name' => ['Rose Gray'], 'track_name' => 'Blink Twice'], 'listened_at' => 1766397000]]],
			'listen no array'     => [ListenType::Single, ['Blink Twice']],
			'no timestamp'        => [ListenType::Single, [['track_metadata' => $listen['track_metadata']]]],
			'timestamp too early' => [ListenType::Import, [['track_metadata' => $listen['track_metadata'], 'listened_at' => 1033430399]]],
			'timestamp string'    => [ListenType::Import, [['track_metadata' => $listen['track_metadata'], 'listened_at' => '1766397000']]],
		];
	}

	#[DataProvider('dataInvalidSubmission')]
	public function testInvalidSubmissionIsRejected(ListenType $type, mixed $payload): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->parser()->parse($type, $payload, self::NOW);
	}
}
