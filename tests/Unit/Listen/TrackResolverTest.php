<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Provider\CoverArtArchive;
use Friendica\Listen\Provider\Deezer;
use Friendica\Listen\Provider\MusicBrainz;
use Friendica\Listen\Repository\Track;
use Friendica\Listen\ResolvedTrack;
use Friendica\Listen\TrackMatcher;
use Friendica\Listen\TrackMetadata;
use Friendica\Listen\TrackResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class TrackResolverTest extends TestCase
{
	use MusicServiceResponses;

	private const DEEZER_SEARCH      = 'https://api.deezer.com/search';
	private const DEEZER_TRACK       = 'https://api.deezer.com/track/';
	private const COVER_ART_ARCHIVE  = 'https://coverartarchive.org/release-group/';
	private const MUSICBRAINZ_ISRC   = 'https://musicbrainz.org/ws/2/isrc/';
	private const MUSICBRAINZ_LOOKUP = 'https://musicbrainz.org/ws/2/recording/';
	private const MUSICBRAINZ_SEARCH = 'https://musicbrainz.org/ws/2/recording?';

	/**
	 * Responses of a search that finds nothing at the music services
	 */
	private const NOT_FOUND = [
		self::DEEZER_SEARCH      => null,
		self::MUSICBRAINZ_SEARCH => null,
	];

	private const DEEZER_RESPONSES = [
		self::DEEZER_SEARCH => 'deezer-search.json',
		self::DEEZER_TRACK  => 'deezer-track.json',
	];

	private function createResolver(array $responses, ?Track $tracks = null): TrackResolver
	{
		$client  = $this->createJsonClient($responses + [self::COVER_ART_ARCHIVE => 'coverartarchive-release-group.json']);
		$matcher = new TrackMatcher();

		return new TrackResolver(
			new MusicBrainz($client, new CoverArtArchive($client), $matcher, 0),
			new Deezer($client, $matcher),
			$tracks ?? $this->createStub(Track::class),
			new NullLogger(),
		);
	}

	public function testGivenMusicBrainzIdIsTakenDirectly(): void
	{
		$resolver = $this->createResolver([self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json']);

		$track = $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', null, '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3'));

		self::assertSame(TrackSource::MusicBrainz, $track?->source);
		self::assertCount(2, $this->requests, 'Recording and cover');
	}

	public function testDeezerTrackIsCompletedWithTheMusicBrainzRecordingOfItsIsrc(): void
	{
		$resolver = $this->createResolver(self::DEEZER_RESPONSES + [
			self::MUSICBRAINZ_ISRC   => 'musicbrainz-isrc.json',
			self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json',
		]);

		$track = $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', 264067));

		self::assertSame(TrackSource::MusicBrainz, $track?->source);
		self::assertSame('9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3', $track->musicbrainzId);
		self::assertSame('GBAYE9701368', $track->isrc);
		self::assertSame('https://coverartarchive.org/release/30702389-5c67-4438-9ea0-2351c8de0f1d/43287476628-500.jpg', $track->albumImage, 'The cover of the Cover Art Archive is preferred, since the ListenBrainz API needs its ids');
		self::assertFalse($track->explicit);
	}

	public function testDeezerCoverIsTakenWhenTheCoverArtArchiveHasNone(): void
	{
		$resolver = $this->createResolver(self::DEEZER_RESPONSES + [
			self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json',
			self::COVER_ART_ARCHIVE  => null,
		]);

		$track = $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', null, '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3'));

		self::assertSame(TrackSource::MusicBrainz, $track?->source);
		self::assertSame('https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg', $track->albumImage);
	}

	public function testDeezerTrackIsTakenWhenMusicBrainzDoesntKnowTheIsrc(): void
	{
		$resolver = $this->createResolver(self::DEEZER_RESPONSES + [self::MUSICBRAINZ_ISRC => null, self::MUSICBRAINZ_SEARCH => null]);

		self::assertSame(TrackSource::Deezer, $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police'))?->source);
	}

	public function testMusicBrainzIsSearchedWhenItDoesntKnowTheIsrc(): void
	{
		$resolver = $this->createResolver(self::DEEZER_RESPONSES + [
			self::MUSICBRAINZ_ISRC   => null,
			self::MUSICBRAINZ_SEARCH => 'musicbrainz-search-bootlegs.json',
		]);

		self::assertSame(TrackSource::Deezer, $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police'))?->source, 'The bootlegs are ambiguous, so the Deezer track is taken');
		self::assertStringStartsWith(self::MUSICBRAINZ_SEARCH, $this->requests[3]);
	}

	public function testMusicBrainzIsSearchedWhenDeezerDoesntKnowTheTrack(): void
	{
		$resolver = $this->createResolver(self::DEEZER_RESPONSES + [
			self::MUSICBRAINZ_SEARCH => 'musicbrainz-search.json',
			self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json',
		]);

		self::assertSame(TrackSource::MusicBrainz, $resolver->resolve(new TrackMetadata('Rose Gray', 'Blink Twice'))?->source);
	}

	public function testFoundTrackIsStoredAndAssigned(): void
	{
		$tracks = $this->createMock(Track::class);
		$tracks->method('getUnresolved')->willReturn([5 => new TrackMetadata('Radiohead', 'Karma Police')]);
		$tracks->expects(self::once())->method('store')->with(self::isInstanceOf(ResolvedTrack::class))->willReturn(9);
		$tracks->expects(self::once())->method('assign')->with(5, 9);
		$tracks->expects(self::never())->method('postpone');

		$this->createResolver(self::DEEZER_RESPONSES + [self::MUSICBRAINZ_ISRC => null, self::MUSICBRAINZ_SEARCH => null], $tracks)->resolveUnresolved(20);
	}

	public function testUnknownTrackIsPostponed(): void
	{
		$tracks = $this->createMock(Track::class);
		$tracks->method('getUnresolved')->willReturn([5 => new TrackMetadata('Nobody', 'Nothing')]);
		$tracks->expects(self::never())->method('store');
		$tracks->expects(self::once())->method('postpone')->with(5);

		$this->createResolver(self::NOT_FOUND, $tracks)->resolveUnresolved(20);
	}

	public function testUnavailableServiceStopsTheBatch(): void
	{
		$tracks = $this->createMock(Track::class);
		$tracks->method('getUnresolved')->willReturn([5 => new TrackMetadata('Radiohead', 'Karma Police'), 6 => new TrackMetadata('Rose Gray', 'Blink Twice')]);
		$tracks->expects(self::never())->method('store');
		$tracks->expects(self::once())->method('postpone')->with(5);

		$this->createResolver([self::DEEZER_SEARCH => self::UNAVAILABLE], $tracks)->resolveUnresolved(20);

		self::assertCount(1, $this->requests);
	}
}
