<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Contact;

use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Listen\Enum\TrackSource;
use Friendica\Listen\Repository\Listen;
use Friendica\Listen\Repository\Track;
use Friendica\Listen\ResolvedTrack;
use Friendica\Listen\TrackMetadata;
use Friendica\Model\Contact as ModelContact;
use Friendica\Module\Contact;
use Friendica\Module\Contact\Listens;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use ReflectionMethod;

final class ListensTest extends FixtureTestCase
{
	private const UID = 1042;

	// remotecontact (public)
	private const CONTACT = 3049;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	private function insertListen(string $artist, string $title, ?int $length, string $created): void
	{
		DBA::insert('item-uri', ['uri' => 'https://domain.tld/activities/' . uniqid()]);
		$this->dice->create(Listen::class)->insert(DBA::lastInsertId(), self::CONTACT, new TrackMetadata($artist, $title, null, $length), $created);
	}

	private function content(int $id): string
	{
		$module = $this->dice->create(Listens::class, [['REQUEST_URI' => '/contact/' . $id . '/listens'] + $_SERVER, ['id' => (string) $id]]);

		return (new ReflectionMethod($module, 'content'))->invoke($module, []);
	}

	public function testPageShowsTheTracks(): void
	{
		$this->insertListen('Rose Gray', 'Blink Twice', 200248, '2026-12-05 10:06:17');
		$this->insertListen('Jamie T', 'Waist 36 Leg 32', null, '2026-12-05 10:57:56');

		$html = $this->content(self::CONTACT);

		self::assertStringContainsString('Blink Twice', $html);
		self::assertStringContainsString('Waist 36 Leg 32', $html);
		self::assertLessThan(strpos($html, 'Blink Twice'), strpos($html, 'Waist 36 Leg 32'));
	}

	/**
	 * @return int Id of the track table entry
	 */
	private function insertFoundListen(): int
	{
		$this->insertListen('Radiohead', 'Karma Police', 264067, '2026-12-05 10:06:17');

		$tracks  = $this->dice->create(Track::class);
		$trackId = $tracks->store(new ResolvedTrack(
			source: TrackSource::Deezer,
			sourceId: '138539981',
			artist: 'Radiohead',
			title: 'Karma Police',
			url: 'https://www.deezer.com/track/138539981',
			albumImage: 'https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg',
			links: ['https://www.deezer.com/track/138539981', 'https://open.spotify.com/track/63OQupATfueTdZMWTxW03A'],
		));
		$tracks->assign((int) DBA::selectFirst('listen-track', ['id'], ['title' => 'Karma Police'])['id'], $trackId);

		return $trackId;
	}

	public function testFoundTrackIsLinkedWithCover(): void
	{
		DI::config()->set('system', 'songlink', false);
		$trackId = $this->insertFoundListen();

		$html = $this->content(self::CONTACT);

		self::assertStringContainsString('/photo/track/80/' . $trackId . '"', $html);
		self::assertStringContainsString('<a href="https://www.deezer.com/track/138539981" target="_blank" rel="noopener noreferrer">Karma Police</a>', $html);
		self::assertStringContainsString('<li><a role="menuitem" href="https://www.deezer.com/track/138539981" target="_blank" rel="noopener noreferrer">Deezer</a></li>', $html);
		self::assertStringContainsString('<li><a role="menuitem" href="https://open.spotify.com/track/63OQupATfueTdZMWTxW03A" target="_blank" rel="noopener noreferrer">Spotify</a></li>', $html);
		self::assertLessThan(strpos($html, '>Spotify</a>'), strpos($html, '>Deezer</a>'));
		self::assertStringNotContainsString('<iframe', $html);
		self::assertStringNotContainsString('Show player', $html);
	}

	public function testFoundTrackGetsTheSongLinkPlayer(): void
	{
		DI::config()->set('system', 'songlink', true);
		$this->insertFoundListen();

		$html = $this->content(self::CONTACT);

		self::assertStringContainsString('<a href="https://song.link/' . htmlspecialchars(urlencode('https://www.deezer.com/track/138539981')) . '"', $html);
		self::assertStringContainsString('<iframe src="https://odesli.co/embed/?url=' . htmlspecialchars(urlencode('https://www.deezer.com/track/138539981')) . '"', $html);
		self::assertStringContainsString('<tr id="listen-player-0" hidden>', $html);
		self::assertStringContainsString("document.getElementById('listen-player-0')", $html);
		self::assertStringContainsString('>Show player</button>', $html);
	}

	public function testPageWithoutTracks(): void
	{
		self::assertStringContainsString('No played tracks known.', $this->content(self::CONTACT));
	}

	public function testUnknownContactIsNotFound(): void
	{
		$this->expectException(NotFoundException::class);

		$this->content(999999);
	}

	public function testVisitorGetsTheLoginForm(): void
	{
		DI::session()->set('uid', 0);

		$html = $this->content(self::CONTACT);

		self::assertStringContainsString('id="id_password"', $html);
		self::assertStringContainsString('name="return_path" value="/contact/' . self::CONTACT . '/listens"', $html);
	}

	public function testTabIsOnlyShownWithListens(): void
	{
		$contact = ModelContact::getAccountById(self::CONTACT);

		self::assertStringNotContainsString('contact/' . self::CONTACT . '/listens', Contact::getTabsHTML($contact, Contact::TAB_PROFILE));

		$this->insertListen('Rose Gray', 'Blink Twice', null, '2026-12-05 10:06:17');

		self::assertStringContainsString('contact/' . self::CONTACT . '/listens', Contact::getTabsHTML($contact, Contact::TAB_LISTENS));
	}
}
