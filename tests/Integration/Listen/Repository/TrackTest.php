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
use Friendica\Listen\Enum\StatisticType;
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

	private function createTrack(string $album = 'OK Computer'): ResolvedTrack
	{
		return new ResolvedTrack(
			source: TrackSource::Deezer,
			sourceId: '138539981',
			artist: 'Radiohead',
			title: 'Karma Police',
			album: $album,
			length: 264000,
			isrc: 'GBAYE9701368',
			url: 'https://www.deezer.com/track/138539981',
			albumImage: 'https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg',
			releaseDate: '1997-05-28',
			explicit: false,
		);
	}

	public function testGetUnresolvedReturnsTheReceivedTrack(): void
	{
		$id = $this->insertListen(new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248, '1065bb12-3fe2-47ab-8c34-9f06eb03f60a'));

		$tracks = $this->tracks->getUnresolved(10);

		self::assertEquals([$id => new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248, '1065bb12-3fe2-47ab-8c34-9f06eb03f60a')], $tracks);
	}

	public function testNewestTracksAreSearchedFirst(): void
	{
		$first  = $this->insertListen(new TrackMetadata('Rose Gray', 'Blink Twice'));
		$second = $this->insertListen(new TrackMetadata('Radiohead', 'Karma Police'));

		self::assertSame([$second, $first], array_keys($this->tracks->getUnresolved(10)));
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

		$trackId = $this->tracks->store($this->createTrack());
		$this->tracks->assign($id, $trackId);

		self::assertGreaterThan(0, $trackId);

		$track = DBA::selectFirst('track', ['source', 'source-id', 'artist', 'isrc', 'album-image', 'release-date', 'explicit', 'created', 'updated'], ['id' => $trackId]);
		self::assertSame(TrackSource::Deezer->value, (int) $track['source']);
		self::assertSame('138539981', $track['source-id']);
		self::assertSame('GBAYE9701368', $track['isrc']);
		self::assertSame('1997-05-28', $track['release-date']);
		self::assertSame(0, (int) $track['explicit']);
		self::assertSame(self::NOW, $track['created']);

		self::assertSame($trackId, (int) DBA::selectFirst('listen-track', ['track-id'], ['id' => $id])['track-id']);
		self::assertSame([], $this->tracks->getUnresolved(10));
	}

	public function testStoringTheSameTrackAgainUpdatesIt(): void
	{
		$first  = $this->tracks->store($this->createTrack());
		$second = $this->tracks->store($this->createTrack('OK Computer OKNOTOK 1997 2017'));

		self::assertSame($first, $second);
		self::assertSame(1, DBA::count('track', ['source' => TrackSource::Deezer->value, 'source-id' => '138539981']));
		self::assertSame('OK Computer OKNOTOK 1997 2017', DBA::selectFirst('track', ['album'], ['id' => $first])['album']);
	}

	public function testRecentListensContainTheFoundTrack(): void
	{
		$id      = $this->insertListen(new TrackMetadata('Radiohead', 'Karma Police'));
		$trackId = $this->tracks->store($this->createTrack());
		$this->tracks->assign($id, $trackId);

		$authorId = (int) DBA::selectFirst('listen', ['author-id'], ['track-id' => $id])['author-id'];
		$listen   = $this->listens->getRecent($authorId, 0, 10)[0];

		self::assertSame($trackId, $listen['track-id']);
		self::assertTrue($listen['album-image']);
	}

	public function testAlbumImageIsReturnedForTheApi(): void
	{
		$listened = new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer');
		$id       = $this->insertListen($listened);
		$authorId = (int) DBA::selectFirst('listen', ['author-id'], ['track-id' => $id])['author-id'];
		$cover    = 'https://coverartarchive.org/release/30702389-5c67-4438-9ea0-2351c8de0f1d/43287476628-500.jpg';

		self::assertNull($this->listens->getAlbumImage($listened->hash()));
		self::assertNull($this->listens->getListens($authorId, null, null, 10)[0]['album-image']);

		$this->tracks->assign($id, $this->tracks->store(new ResolvedTrack(TrackSource::MusicBrainz, '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3', 'Radiohead', 'Karma Police', albumImage: $cover)));

		self::assertSame($cover, $this->listens->getAlbumImage($listened->hash()));
		self::assertSame($cover, $this->listens->getListens($authorId, null, null, 10)[0]['album-image']);

		$releases = $this->listens->getTop($authorId, StatisticType::Releases, '2026-12-01 00:00:00', '2026-12-31 00:00:00', 0, 10);
		self::assertSame([['artist' => 'Radiohead', 'title' => null, 'album' => 'OK Computer', 'album-image' => $cover, 'count' => 1]], $releases);
	}
}
