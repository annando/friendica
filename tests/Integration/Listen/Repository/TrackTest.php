<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Listen\Repository;

use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Listen\Enum\MusicService;
use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Repository\Listen;
use Friendica\Listen\Repository\Track;
use Friendica\Listen\ResolvedTrack;
use Friendica\Listen\TrackMetadata;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\Clock\FrozenClock;

final class TrackTest extends FixtureTestCase
{
	private const NOW = '2026-12-08 12:00:00';

	private Track $tracks;
	private Listen $listens;

	protected function setUp(): void
	{
		parent::setUp();

		$clock         = new FrozenClock(new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')));
		$this->tracks  = new Track($this->dice->create(Database::class), $this->dice->create(DbaDefinition::class), $clock);
		$this->listens = new Listen($this->dice->create(Database::class), $this->dice->create(DbaDefinition::class), $clock);
	}

	/**
	 * @return int Id of the listen-track table entry
	 */
	private function insertListen(TrackMetadata $track): int
	{
		DBA::insert('item-uri', ['uri' => 'https://pleroma.example/activities/' . uniqid()]);
		$uriId = DBA::lastInsertId();

		$url = 'https://pleroma.example/users/' . uniqid();
		DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => $url]);

		$this->listens->insert($uriId, DBA::lastInsertId(), $track, '2026-12-05 10:06:17');

		return (int) DBA::selectFirst('listen-track', ['id'], ['hash' => $track->hash()])['id'];
	}

	private function createTrack(array $links = [], array $genres = []): ResolvedTrack
	{
		return new ResolvedTrack(
			source: TrackSource::Deezer,
			sourceId: '138539981',
			artist: 'Radiohead',
			title: 'Karma Police',
			album: 'OK Computer',
			length: 264000,
			isrc: 'GBAYE9701368',
			url: 'https://www.deezer.com/track/138539981',
			albumImage: 'https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg',
			releaseDate: '1997-05-28',
			explicit: false,
			genres: $genres,
			links: $links,
		);
	}

	public function testGetUnresolvedReturnsTheReceivedTrack(): void
	{
		$id = $this->insertListen(new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248, '1065bb12-3fe2-47ab-8c34-9f06eb03f60a'));

		$tracks = $this->tracks->getUnresolved(10);

		self::assertEquals([$id => new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248, '1065bb12-3fe2-47ab-8c34-9f06eb03f60a')], $tracks);
	}

	public function testPostponedTrackIsDueAfterOneDay(): void
	{
		$id = $this->insertListen(new TrackMetadata('Rose Gray', 'Blink Twice'));

		$this->tracks->postpone($id);

		$row = DBA::selectFirst('listen-track', ['resolve-attempts', 'next-resolve'], ['id' => $id]);
		self::assertSame(1, (int) $row['resolve-attempts']);
		self::assertSame('2026-12-09 12:00:00', $row['next-resolve']);
		self::assertSame([], $this->tracks->getUnresolved(10));

		$this->tracks->postpone($id);
		self::assertSame('2026-12-10 12:00:00', DBA::selectFirst('listen-track', ['next-resolve'], ['id' => $id])['next-resolve'], 'The waiting time is doubled');
	}

	public function testTrackIsntSearchedAfterTheMaximumNumberOfAttempts(): void
	{
		$id = $this->insertListen(new TrackMetadata('Rose Gray', 'Blink Twice'));
		DBA::update('listen-track', ['resolve-attempts' => Track::MAX_RESOLVE_ATTEMPTS, 'next-resolve' => '2026-12-01 00:00:00'], ['id' => $id]);

		self::assertSame([], $this->tracks->getUnresolved(10));
	}

	public function testStoreAndAssign(): void
	{
		$id = $this->insertListen(new TrackMetadata('Radiohead', 'Karma Police'));

		$trackId = $this->tracks->store($this->createTrack(
			['https://www.deezer.com/track/138539981', 'https://open.spotify.com/track/63OQupATfueTdZMWTxW03A', 'https://www.deezer.com/track/1', 'https://example.com/track/1'],
			['Alternative', 'alternative', 'Rock'],
		));
		$this->tracks->assign($id, $trackId);

		self::assertGreaterThan(0, $trackId);

		$track = DBA::selectFirst('track', ['source', 'source-id', 'artist', 'isrc', 'album-image', 'release-date', 'explicit', 'created', 'updated'], ['id' => $trackId]);
		self::assertSame(TrackSource::Deezer->value, (int) $track['source']);
		self::assertSame('138539981', $track['source-id']);
		self::assertSame('GBAYE9701368', $track['isrc']);
		self::assertSame('1997-05-28', $track['release-date']);
		self::assertSame(0, (int) $track['explicit']);
		self::assertSame(self::NOW, $track['created']);

		self::assertSame(['Alternative', 'Rock'], array_column(DBA::selectToArray('track-genre', ['genre'], ['track-id' => $trackId], ['order' => ['genre']]), 'genre'));

		$services = DBA::selectToArray('track-service', ['service', 'service-id', 'url'], ['track-id' => $trackId], ['order' => ['service']]);
		self::assertSame([
			['service' => MusicService::Spotify->value, 'service-id' => '63OQupATfueTdZMWTxW03A', 'url' => 'https://open.spotify.com/track/63OQupATfueTdZMWTxW03A'],
			['service' => MusicService::Deezer->value, 'service-id' => '138539981', 'url' => 'https://www.deezer.com/track/138539981'],
		], array_map(fn (array $service): array => ['service' => (int) $service['service'], 'service-id' => $service['service-id'], 'url' => $service['url']], $services));

		self::assertSame($trackId, (int) DBA::selectFirst('listen-track', ['track-id'], ['id' => $id])['track-id']);
		self::assertSame([], $this->tracks->getUnresolved(10));
	}

	public function testStoringTheSameTrackAgainUpdatesIt(): void
	{
		$first  = $this->tracks->store($this->createTrack(['https://www.deezer.com/track/138539981'], ['Alternative']));
		$second = $this->tracks->store($this->createTrack([], ['Rock']));

		self::assertSame($first, $second);
		self::assertSame(1, DBA::count('track', ['source' => TrackSource::Deezer->value, 'source-id' => '138539981']));
		self::assertSame(['Rock'], array_column(DBA::selectToArray('track-genre', ['genre'], ['track-id' => $first]), 'genre'));
		self::assertSame(0, DBA::count('track-service', ['track-id' => $first]));
	}

	public function testRecentListensContainTheFoundTrack(): void
	{
		$id      = $this->insertListen(new TrackMetadata('Radiohead', 'Karma Police'));
		$trackId = $this->tracks->store($this->createTrack(['https://www.deezer.com/track/138539981']));
		$this->tracks->assign($id, $trackId);

		$authorId = (int) DBA::selectFirst('listen', ['author-id'], ['track-id' => $id])['author-id'];
		$listen   = $this->listens->getRecent($authorId, 0, 10)[0];

		self::assertSame($trackId, $listen['track-id']);
		self::assertSame('https://www.deezer.com/track/138539981', $listen['track-url']);
		self::assertTrue($listen['album-image']);
		self::assertSame([MusicService::Deezer->value => 'https://www.deezer.com/track/138539981'], $listen['links']);
	}
}
