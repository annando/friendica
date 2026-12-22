<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Listen\Repository\Listen;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Proxy;

/**
 * List of the tracks someone recently listened to, used on the contact and on the profile pages
 */
final readonly class ListenList
{
	private const ITEMS_PER_PAGE = 50;

	private const MILLISECONDS_PER_MINUTE = 60000;
	private const MILLISECONDS_PER_SECOND = 1000;

	public function __construct(
		private Listen $listens,
		private L10n $l10n,
		private Arguments $args,
		private BaseURL $baseUrl,
	) {}

	/**
	 * @param int $authorId Public contact id (uid=0) of the listener
	 * @throws \Exception
	 */
	public function getHTML(int $authorId): string
	{
		$pager  = new Pager($this->l10n, $this->args->getQueryString(), self::ITEMS_PER_PAGE);
		$tracks = [];
		foreach ($this->listens->getRecent($authorId, $pager->getStart(), $pager->getItemsPerPage()) as $listen) {
			$tracks[] = [
				'cover'  => $listen['album-image'] ? $this->baseUrl . '/photo/track/' . Proxy::PIXEL_THUMB . '/' . $listen['track-id'] : '',
				'artist' => $listen['artist'],
				'title'  => $listen['title'],
				'album'  => $listen['album'] ?? '',
				'length' => isset($listen['length']) ? sprintf('%d:%02d', intdiv($listen['length'], self::MILLISECONDS_PER_MINUTE), intdiv($listen['length'] % self::MILLISECONDS_PER_MINUTE, self::MILLISECONDS_PER_SECOND)) : '',
				'ago'    => $this->l10n->relativeTime($listen['created']),
				'date'   => $this->l10n->fullDateTime($listen['created']),
				'utc'    => DateTimeFormat::utc($listen['created']),
			];
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('contact/listens.tpl'), [
			'$title'     => $this->l10n->t('Recently played tracks'),
			'$artist'    => $this->l10n->t('Artist'),
			'$track'     => $this->l10n->t('Title'),
			'$album'     => $this->l10n->t('Album'),
			'$length'    => $this->l10n->t('Length'),
			'$played'    => $this->l10n->t('Played'),
			'$tracks'    => $tracks,
			'$no_tracks' => $this->l10n->t('No played tracks known.'),
			'$paginate'  => $pager->renderMinimal(count($tracks)),
		]);
	}
}
