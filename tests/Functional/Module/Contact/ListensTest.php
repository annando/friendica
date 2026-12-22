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
		self::assertStringContainsString('<td>3:20</td>', $html);
		self::assertStringContainsString('Waist 36 Leg 32', $html);
		self::assertLessThan(strpos($html, 'Blink Twice'), strpos($html, 'Waist 36 Leg 32'));
	}

	public function testFoundTrackIsShownWithCover(): void
	{
		$this->insertListen('Radiohead', 'Karma Police', 264067, '2026-12-05 10:06:17');

		self::assertStringNotContainsString('/photo/track/', $this->content(self::CONTACT));

		$tracks  = $this->dice->create(Track::class);
		$trackId = $tracks->store(new ResolvedTrack(TrackSource::Deezer, '138539981', 'Radiohead', 'Karma Police', albumImage: 'https://cdn-images.dzcdn.net/images/cover/05a186e0a859a36f9cd51cdae2158fe1/1000x1000-000000-80-0-0.jpg'));
		$tracks->assign((int) DBA::selectFirst('listen-track', ['id'], ['title' => 'Karma Police'])['id'], $trackId);

		self::assertStringContainsString('/photo/track/80/' . $trackId . '"', $this->content(self::CONTACT));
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
