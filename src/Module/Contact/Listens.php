<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Contact;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Page;
use Friendica\BaseModule;
use Friendica\Content\Nav;
use Friendica\Content\Pager;
use Friendica\Content\Widget\VCard;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Listen\Enum\MusicService;
use Friendica\Listen\Repository\Listen;
use Friendica\Model\Contact as ModelContact;
use Friendica\Module\Contact;
use Friendica\Module\Response;
use Friendica\Module\Security\Login;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Profiler;
use Friendica\Util\Proxy;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Shows the tracks a contact recently listened to
 */
class Listens extends BaseModule
{
	private const ITEMS_PER_PAGE = 50;

	/**
	 * Music services whose links are displayed, in this order
	 */
	private const SERVICES = [MusicService::Deezer, MusicService::Spotify, MusicService::AppleMusic, MusicService::Tidal, MusicService::YouTube, MusicService::SoundCloud, MusicService::Audius, MusicService::Bandcamp, MusicService::Jamendo];

	/**
	 * Music services that song.link supports
	 */
	private const SONGLINK_SERVICES = [MusicService::Deezer, MusicService::Spotify, MusicService::AppleMusic, MusicService::Tidal, MusicService::YouTube, MusicService::SoundCloud, MusicService::Audius];

	private const SONGLINK_PAGE   = 'https://song.link/';
	private const SONGLINK_PLAYER = 'https://odesli.co/embed/?url=';

	public function __construct(
		private Page $page,
		private readonly IHandleUserSessions $userSession,
		private readonly Listen $listens,
		private readonly IManageConfigValues $config,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function content(array $request = []): string
	{
		if (!$this->userSession->getLocalUserId()) {
			return Login::form($this->server['REQUEST_URI']);
		}

		$pcid = ModelContact::getPublicContactId(intval($this->parameters['id']), $this->userSession->getLocalUserId());
		if (!$pcid) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$contact = ModelContact::getAccountById($pcid);
		if (empty($contact) || $contact['deleted'] || $contact['network'] == Protocol::PHANTOM) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$this->page['aside'] .= VCard::getHTML($contact, true);
		Nav::setSelected('contacts');
		Contact::setPageTitle($contact);

		$pager    = new Pager($this->l10n, $this->args->getQueryString(), self::ITEMS_PER_PAGE);
		$songlink = (bool) $this->config->get('system', 'songlink');

		$tracks = [];
		foreach ($this->listens->getRecent($contact['id'], $pager->getStart(), $pager->getItemsPerPage()) as $listen) {
			$services = $this->getServices($listen['links']);
			$link     = $songlink ? $this->getSongLinkLink($listen['links']) : '';

			$tracks[] = [
				'artist'   => $listen['artist'],
				'title'    => $listen['title'],
				'album'    => $listen['album'] ?? '',
				'ago'      => $this->l10n->relativeDateTime($listen['created']),
				'date'     => $this->l10n->fullDateTime($listen['created']),
				'utc'      => DateTimeFormat::utc($listen['created']),
				'cover'    => $listen['album-image'] ? $this->baseUrl . '/photo/track/' . Proxy::PIXEL_THUMB . '/' . $listen['track-id'] : '',
				'url'      => ($link !== '') ? self::SONGLINK_PAGE . urlencode($link) : ($services[0]['url'] ?? $listen['track-url'] ?? ''),
				'player'   => ($link !== '') ? self::SONGLINK_PLAYER . urlencode($link) : '',
				'services' => $services,
			];
		}

		return Contact::getTabsHTML($contact, Contact::TAB_LISTENS) . Renderer::replaceMacros(Renderer::getMarkupTemplate('contact/listens.tpl'), [
			'$title'     => $this->t('Recently played tracks'),
			'$artist'    => $this->t('Artist'),
			'$track'     => $this->t('Title'),
			'$album'     => $this->t('Album'),
			'$played'    => $this->t('Played'),
			'$tracks'    => $tracks,
			'$no_tracks' => $this->t('No played tracks known.'),
			'$play'      => $this->t('Play'),
			'$player'    => $this->t('Show player'),
			'$paginate'  => $pager->renderMinimal(count($tracks)),
		]);
	}

	/**
	 * @param array<int, string> $links Links to the music services, indexed by the MusicService value
	 * @return array<int, array{name: string, url: string}> Links to the music services, in the order of preference
	 */
	private function getServices(array $links): array
	{
		$services = [];
		foreach (self::SERVICES as $service) {
			if (isset($links[$service->value])) {
				$services[] = ['name' => $service->getName(), 'url' => $links[$service->value]];
			}
		}
		return $services;
	}

	/**
	 * @param array<int, string> $links Links to the music services, indexed by the MusicService value
	 * @return string Link to the preferred music service that song.link supports, empty if there is none
	 */
	private function getSongLinkLink(array $links): string
	{
		foreach (self::SONGLINK_SERVICES as $service) {
			if (isset($links[$service->value])) {
				return $links[$service->value];
			}
		}
		return '';
	}
}
