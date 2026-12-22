<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen;

use Friendica\App\BaseURL;
use Friendica\Core\L10n;
use Friendica\Event\ProfileTabsEvent;
use Friendica\Listen\Repository\Listen;

/**
 * Adds the "Music" tab after the photos to the profile of users with listens
 */
final readonly class ProfileTab
{
	public function __construct(
		private Listen $listens,
		private L10n $l10n,
		private BaseURL $baseUrl,
	) {}

	public function __invoke(ProfileTabsEvent $event): void
	{
		if (!$this->listens->hasListensOfUser($event->getNickname())) {
			return;
		}

		$tabs     = $event->getTabsArray();
		$position = array_search('photo-tab', array_column($tabs, 'id'), true);

		array_splice($tabs, $position === false ? count($tabs) : $position + 1, 0, [[
			'label'     => $this->l10n->t('Music'),
			'url'       => $this->baseUrl . '/profile/' . $event->getNickname() . '/listens',
			'sel'       => $event->getTab() === 'listens' ? 'active' : '',
			'title'     => $this->l10n->t('Recently played tracks'),
			'id'        => 'listens-tab',
			'accesskey' => 'j',
		]]);

		$event->setTabsArray($tabs);
	}
}
