<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen\Provider;

use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Exception\ServiceUnavailableException;
use Friendica\Listen\Provider\CoverArtArchive;
use Friendica\Listen\Provider\MusicBrainz;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use Friendica\Test\Unit\Listen\MusicServiceResponses;
use PHPUnit\Framework\TestCase;

final class MusicBrainzTest extends TestCase
{
	use MusicServiceResponses;

	private const RECORDING = '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3';

	private const COVER = 'https://coverartarchive.org/release/30702389-5c67-4438-9ea0-2351c8de0f1d/43287476628-500.jpg';

	private const COVER_ART_ARCHIVE = 'https://coverartarchive.org/release-group/';

	private function createMusicBrainz(array $responses): MusicBrainz
	{
		$client = $this->createJsonClient($responses + [self::COVER_ART_ARCHIVE => 'coverartarchive-release-group.json']);

		return new MusicBrainz($client, new CoverArtArchive($client), new TrackMatcher(), 0);
	}

	public function testLookupReturnsTheRecording(): void
	{
		$musicBrainz = $this->createMusicBrainz(['https://musicbrainz.org/ws/2/recording/' => 'musicbrainz-recording.json']);

		$track = $musicBrainz->lookup(self::RECORDING, new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer'));

		self::assertNotNull($track);
		self::assertSame(TrackSource::MusicBrainz, $track->source);
		self::assertSame(self::RECORDING, $track->sourceId);
		self::assertSame(self::RECORDING, $track->musicbrainzId);
		self::assertSame('Radiohead', $track->artist);
		self::assertSame('Karma Police', $track->title);
		self::assertSame('OK Computer', $track->album);
		self::assertSame(262426, $track->length);
		self::assertSame('GBAYE9701368', $track->isrc);
		self::assertSame('https://musicbrainz.org/recording/' . self::RECORDING, $track->url);
		self::assertSame(self::COVER, $track->albumImage);
		self::assertSame('1997-05-21', $track->releaseDate);
		self::assertNull($track->explicit);

		self::assertSame('https://musicbrainz.org/ws/2/recording/' . self::RECORDING . '?fmt=json&inc=artist-credits%2Breleases%2Brelease-groups%2Bisrcs', $this->requests[0]);
		self::assertSame(self::COVER_ART_ARCHIVE . 'b1392450-e666-3926-a536-22c65f834433', $this->requests[1]);
	}

	public function testLookupWithoutCover(): void
	{
		$musicBrainz = $this->createMusicBrainz(['https://musicbrainz.org/ws/2/recording/' => 'musicbrainz-recording.json', self::COVER_ART_ARCHIVE => null]);

		self::assertNull($musicBrainz->lookup(self::RECORDING, new TrackMetadata('Radiohead', 'Karma Police'))?->albumImage);
	}

	public function testLookupOfUnknownRecording(): void
	{
		$musicBrainz = $this->createMusicBrainz(['https://musicbrainz.org/ws/2/recording/' => null]);

		self::assertNull($musicBrainz->lookup(self::RECORDING, new TrackMetadata('Radiohead', 'Karma Police')));
	}

	public function testUnavailableServiceIsRequestedThreeTimes(): void
	{
		$musicBrainz = $this->createMusicBrainz(['https://musicbrainz.org/ws/2/recording/' => self::UNAVAILABLE]);

		try {
			$musicBrainz->lookup(self::RECORDING, new TrackMetadata('Radiohead', 'Karma Police'));
			self::fail('Exception expected');
		} catch (ServiceUnavailableException) {
			self::assertCount(3, $this->requests);
		}
	}

	public function testFindByIsrcFetchesTheMatchingRecording(): void
	{
		$musicBrainz = $this->createMusicBrainz([
			'https://musicbrainz.org/ws/2/isrc/'      => 'musicbrainz-isrc.json',
			'https://musicbrainz.org/ws/2/recording/' => 'musicbrainz-recording.json',
		]);

		$track = $musicBrainz->findByIsrc('GBAYE9701424', new TrackMetadata('Radiohead', 'Karma Police'));

		self::assertSame(self::RECORDING, $track?->sourceId);
		self::assertSame('GBAYE9701424', $track->isrc);
		self::assertSame(self::COVER, $track->albumImage);
		self::assertStringStartsWith('https://musicbrainz.org/ws/2/isrc/GBAYE9701424?', $this->requests[0]);
		self::assertStringStartsWith('https://musicbrainz.org/ws/2/recording/' . self::RECORDING . '?', $this->requests[1]);
	}

	public function testFindByIsrcIgnoresOtherTracks(): void
	{
		$musicBrainz = $this->createMusicBrainz(['https://musicbrainz.org/ws/2/isrc/' => 'musicbrainz-isrc.json']);

		self::assertNull($musicBrainz->findByIsrc('GBAYE9701368', new TrackMetadata('Rose Gray', 'Blink Twice')));
		self::assertCount(1, $this->requests);
	}

	public function testSearchTakesRecordingOnOfficialRelease(): void
	{
		$musicBrainz = $this->createMusicBrainz([
			'https://musicbrainz.org/ws/2/recording?' => 'musicbrainz-search.json',
			'https://musicbrainz.org/ws/2/recording/' => 'musicbrainz-recording.json',
		]);

		self::assertNotNull($musicBrainz->search(new TrackMetadata('Rose Gray', 'Blink Twice', null, 200248)));
		self::assertStringContainsString('query=' . rawurlencode('artist:"Rose Gray" AND recording:"Blink Twice"') . '&', $this->requests[0]);
		self::assertStringStartsWith('https://musicbrainz.org/ws/2/recording/1065bb12-3fe2-47ab-8c34-9f06eb03f60a?', $this->requests[1]);
	}

	public function testSearchEscapesQuotes(): void
	{
		$musicBrainz = $this->createMusicBrainz(['https://musicbrainz.org/ws/2/recording?' => 'musicbrainz-search.json']);

		$musicBrainz->search(new TrackMetadata('The "Band"', 'Song'));
		self::assertStringContainsString(rawurlencode('artist:"The \"Band\"" AND recording:"Song"'), $this->requests[0]);
	}

	public function testSearchIgnoresAmbiguousBootlegs(): void
	{
		$musicBrainz = $this->createMusicBrainz(['https://musicbrainz.org/ws/2/recording?' => 'musicbrainz-search-bootlegs.json']);

		self::assertNull($musicBrainz->search(new TrackMetadata('Radiohead', 'Karma Police')));
		self::assertCount(1, $this->requests);
	}
}
