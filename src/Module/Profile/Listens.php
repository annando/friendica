<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Profile;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\BaseModule;
use Friendica\Content\ListenList;
use Friendica\Content\Nav;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\Contact;
use Friendica\Model\Profile;
use Friendica\Module\BaseProfile;
use Friendica\Module\Response;
use Friendica\Network\HTTPException;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Shows the tracks a user recently listened to
 */
class Listens extends BaseModule
{
	public function __construct(
		private readonly AppHelper $appHelper,
		private readonly IHandleUserSessions $userSession,
		private readonly IManageConfigValues $config,
		private readonly ListenList $listenList,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		if ($this->config->get('system', 'block_public') && !$this->userSession->isAuthenticated()) {
			throw new HTTPException\NotFoundException($this->t('User not found.'));
		}

		$profile = Profile::load($this->appHelper, $this->parameters['nickname']);
		if (empty($profile)) {
			throw new HTTPException\NotFoundException($this->t('User not found.'));
		}

		if (!empty($profile['hidewall']) && !$this->userSession->isAuthenticated()) {
			$this->baseUrl->redirect('profile/' . $profile['nickname'] . '/restricted');
		}

		$is_owner = $profile['uid'] == $this->userSession->getLocalUserId();
		if ($is_owner) {
			Nav::setSelected('home');
		}

		return BaseProfile::getTabsHTML('listens', $is_owner, $profile['nickname'], (bool) $profile['hide-friends']) . $this->listenList->getHTML(Contact::getPublicIdByUserId($profile['uid']));
	}
}
