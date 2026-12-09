<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Provider\Audius;
use Friendica\Listen\Provider\Deezer;
use Friendica\Listen\Provider\ITunes;
use Friendica\Listen\Provider\Jamendo;
use Friendica\Listen\Provider\MusicBrainz;
use Friendica\Listen\Provider\YouTube;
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
	private const DEEZER_ALBUM       = 'https://api.deezer.com/album/';
	private const MUSICBRAINZ_ISRC   = 'https://musicbrainz.org/ws/2/isrc/';
	private const MUSICBRAINZ_LOOKUP = 'https://musicbrainz.org/ws/2/recording/';
	private const MUSICBRAINZ_SEARCH = 'https://musicbrainz.org/ws/2/recording?';
	private const ITUNES_SEARCH      = 'https://itunes.apple.com/search';
	private const AUDIUS_SEARCH      = 'https://api.audius.co/v1/tracks/search';
	private const JAMENDO_SEARCH     = 'https://api.jamendo.com/v3.0/tracks/';
	private const YOUTUBE_SEARCH     = 'https://www.googleapis.com/youtube/v3/search';
	private const YOUTUBE_VIDEOS     = 'https://www.googleapis.com/youtube/v3/videos';

	/**
	 * Responses of a search that finds nothing at the services without credentials
	 */
	private const NOT_FOUND = [
		self::DEEZER_SEARCH      => null,
		self::MUSICBRAINZ_SEARCH => null,
		self::ITUNES_SEARCH      => null,
		self::AUDIUS_SEARCH      => null,
	];

	private const YOUTUBE_RESPONSES = [
		self::YOUTUBE_SEARCH => 'youtube-search.json',
		self::YOUTUBE_VIDEOS => 'youtube-videos.json',
	];

	private const DEEZER_RESPONSES = [
		self::DEEZER_SEARCH => 'deezer-search.json',
		self::DEEZER_TRACK  => 'deezer-track.json',
		self::DEEZER_ALBUM  => 'deezer-album.json',
		self::AUDIUS_SEARCH => null,
	];

	private function createResolver(array $responses, ?Track $tracks = null, string $jamendoClientId = '', string $youTubeApiKey = ''): TrackResolver
	{
		$client  = $this->createJsonClient($responses);
		$matcher = new TrackMatcher();

		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturnMap([
			['system', 'jamendo_client_id', null, $jamendoClientId],
			['system', 'youtube_api_key', null, $youTubeApiKey],
		]);

		return new TrackResolver(
			new MusicBrainz($client, $matcher, 0),
			new Deezer($client, $matcher),
			new ITunes($client, $matcher),
			new Audius($client, $matcher),
			new Jamendo($client, $matcher, $config),
			new YouTube($client, $matcher, $config),
			$tracks ?? $this->createMock(Track::class),
			new NullLogger(),
		);
	}

	public function testGivenMusicBrainzIdIsTakenDirectly(): void
	{
		$resolver = $this->createResolver([self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json', self::AUDIUS_SEARCH => null]);

		$track = $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', null, '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3'));

		self::assertSame(TrackSource::MusicBrainz, $track?->source);
		self::assertCount(3, $this->requests, 'Recording, cover and Audius');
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
		self::assertSame('https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg', $track->albumImage, 'The Deezer cover is taken, the Cover Art Archive is not requested');
		self::assertFalse($track->explicit);
		self::assertContains('https://www.deezer.com/track/138539981', $track->links);
		self::assertNotContains('https://coverartarchive.org/release-group/b1392450-e666-3926-a536-22c65f834433/front-500', $this->requests);
	}

	public function testDeezerTrackIsTakenWhenMusicBrainzDoesntKnowTheIsrc(): void
	{
		$resolver = $this->createResolver(self::DEEZER_RESPONSES + [self::MUSICBRAINZ_ISRC => null]);

		self::assertSame(TrackSource::Deezer, $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police'))?->source);
	}

	public function testMusicBrainzIsSearchedWhenDeezerDoesntKnowTheTrack(): void
	{
		$resolver = $this->createResolver(self::DEEZER_RESPONSES + [
			self::MUSICBRAINZ_SEARCH => 'musicbrainz-search.json',
			self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json',
		]);

		self::assertSame(TrackSource::MusicBrainz, $resolver->resolve(new TrackMetadata('Rose Gray', 'Blink Twice'))?->source);
	}

	public function testITunesIsSearchedAfterMusicBrainz(): void
	{
		$resolver = $this->createResolver([
			self::DEEZER_SEARCH      => null,
			self::MUSICBRAINZ_SEARCH => 'musicbrainz-search-bootlegs.json',
			self::ITUNES_SEARCH      => 'itunes-search.json',
			self::AUDIUS_SEARCH      => null,
		]);

		self::assertSame(TrackSource::ITunes, $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police'))?->source);
	}

	public function testFoundTrackIsStoredAndAssigned(): void
	{
		$tracks = $this->createMock(Track::class);
		$tracks->method('getUnresolved')->willReturn([5 => new TrackMetadata('Radiohead', 'Karma Police')]);
		$tracks->expects(self::once())->method('store')->with(self::isInstanceOf(ResolvedTrack::class))->willReturn(9);
		$tracks->expects(self::once())->method('assign')->with(5, 9);
		$tracks->expects(self::never())->method('postpone');

		$this->createResolver(self::DEEZER_RESPONSES + [self::MUSICBRAINZ_ISRC => null], $tracks)->resolveUnresolved(20);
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
		$tracks->expects(self::never())->method('postpone');

		$this->createResolver([self::DEEZER_SEARCH => self::UNAVAILABLE], $tracks)->resolveUnresolved(20);

		self::assertCount(1, $this->requests);
	}

	public function testFoundTrackIsComplementedWithAudius(): void
	{
		$resolver = $this->createResolver([self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json', self::AUDIUS_SEARCH => 'audius-search.json']);

		$track = $resolver->resolve(new TrackMetadata('deadmau5', 'Unlucky (Work in progress)', null, null, '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3'));

		self::assertSame(TrackSource::MusicBrainz, $track?->source);
		self::assertContains('https://audius.co/deadmau5/deadmau5-unlucky-work-in-progress-333797', $track->links);
	}

	public function testAudiusIsSearchedAfterITunes(): void
	{
		$resolver = $this->createResolver([self::AUDIUS_SEARCH => 'audius-search.json'] + self::NOT_FOUND);

		self::assertSame(TrackSource::Audius, $resolver->resolve(new TrackMetadata('deadmau5', 'Unlucky (Work in progress)'))?->source);
	}

	public function testJamendoIsOnlySearchedWithClientId(): void
	{
		$resolver = $this->createResolver([self::JAMENDO_SEARCH => 'jamendo-search.json'] + self::NOT_FOUND, null, '0123abcd');

		self::assertSame(TrackSource::Jamendo, $resolver->resolve(new TrackMetadata('fankel', 'mañana será tarde'))?->source);
	}

	public function testYouTubeIsSearchedLast(): void
	{
		$resolver = $this->createResolver(self::YOUTUBE_RESPONSES + [self::JAMENDO_SEARCH => 'jamendo-search.json'] + self::NOT_FOUND, null, '0123abcd', 'AIzaTestKey');

		self::assertSame(TrackSource::YouTube, $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police'))?->source);
		self::assertCount(7, $this->requests, 'Deezer, MusicBrainz, iTunes, Audius, Jamendo, YouTube search and videos');
	}

	public function testFoundTrackIsComplementedWithYouTubeMusic(): void
	{
		$resolver = $this->createResolver(self::YOUTUBE_RESPONSES + self::DEEZER_RESPONSES + [self::MUSICBRAINZ_ISRC => null], null, '', 'AIzaTestKey');

		$track = $resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', 264067));

		self::assertSame(TrackSource::Deezer, $track?->source);
		self::assertSame(['https://www.deezer.com/track/138539981', 'https://music.youtube.com/watch?v=topicKarma1'], $track->links);
	}

	public function testTrackWithYouTubeLinkIsNotComplemented(): void
	{
		$resolver = $this->createResolver([self::MUSICBRAINZ_LOOKUP => 'musicbrainz-recording.json', self::AUDIUS_SEARCH => null], null, '', 'AIzaTestKey');

		$resolver->resolve(new TrackMetadata('Radiohead', 'Karma Police', 'OK Computer', null, '9e2ad5bc-c6f9-40d2-a36f-3122ee2072a3'));

		self::assertCount(3, $this->requests, 'Recording, cover and Audius, the recording contains a YouTube link');
	}

	public function testRefusingServiceIsSkippedForTheRestOfTheBatch(): void
	{
		$tracks = $this->createMock(Track::class);
		$tracks->method('getUnresolved')->willReturn([5 => new TrackMetadata('Nobody', 'Nothing'), 6 => new TrackMetadata('Nobody', 'Else')]);
		$tracks->expects(self::exactly(2))->method('postpone');

		$this->createResolver([self::YOUTUBE_SEARCH => [400, 'youtube-key-invalid.json']] + self::NOT_FOUND, $tracks, '', 'AIzaTestKey')->resolveUnresolved(20);

		self::assertCount(1, array_filter($this->requests, fn (string $url): bool => str_starts_with($url, self::YOUTUBE_SEARCH)));
	}
}
