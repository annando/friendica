<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Settings;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Listen\ScrobbleToken;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Token for scrobbler clients that submit listens via the ListenBrainz API
 */
class Scrobbling extends BaseSettings
{
	public function __construct(private readonly ScrobbleToken $scrobbleToken, IHandleUserSessions $session, App\Page $page, L10n $l10n, App\BaseURL $baseUrl, App\Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			return;
		}

		BaseSettings::checkFormSecurityTokenRedirectOnError('/settings/scrobbling', 'settings_scrobbling');

		if (isset($request['generate'])) {
			$this->scrobbleToken->create($uid);
		} elseif (isset($request['remove'])) {
			$this->scrobbleToken->remove($uid);
		}

		$this->baseUrl->redirect('settings/scrobbling', true);
	}

	protected function content(array $request = []): string
	{
		parent::content($request);

		$token = $this->scrobbleToken->get($this->session->getLocalUserId());

		$tpl = Renderer::getMarkupTemplate('settings/scrobbling.tpl');
		return Renderer::replaceMacros($tpl, [
			'$form_security_token' => BaseSettings::getFormSecurityToken('settings_scrobbling'),
			'$title'               => $this->t('Scrobbling'),
			'$description'         => $this->t('Scrobbler apps like Pano Scrobbler can submit the tracks you listen to via the ListenBrainz API. Enter the URL and the token below as a custom ListenBrainz server in the app.'),
			'$public'              => $this->t('Your listens are public. Every listen that is submitted while you listen is sent to your followers, imported listens are only stored on this server.'),
			'$url_label'           => $this->t('API URL'),
			'$url'                 => $this->baseUrl . '/api/listenbrainz/',
			'$token_label'         => $this->t('Token'),
			'$token'               => $token,
			'$no_token'            => $this->t('You have no token yet.'),
			'$generate'            => $token ? $this->t('Generate a new token') : $this->t('Generate a token'),
			'$remove'              => $this->t('Remove the token'),
			'$generate_hint'       => $this->t('A new token replaces the previous one, apps that use the previous token can no longer submit listens.'),
		]);
	}
}
