<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Settings;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\Database;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Security\SubsonicPassword;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

class OAuth extends BaseSettings
{
	public function __construct(private readonly Database $database, private readonly SubsonicPassword $subsonicPassword, IHandleUserSessions $session, App\Page $page, L10n $l10n, App\BaseURL $baseUrl, App\Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		if (!$this->session->getLocalUserId()) {
			return;
		}

		if (isset($request['subsonic'])) {
			BaseSettings::checkFormSecurityTokenRedirectOnError('/settings/oauth', 'settings_oauth');

			if ($request['subsonic'] === 'generate') {
				$this->subsonicPassword->generate($this->session->getLocalUserId());
			} elseif ($request['subsonic'] === 'delete') {
				$this->subsonicPassword->delete($this->session->getLocalUserId());
			}
			$this->baseUrl->redirect('settings/oauth', true);
		}

		if (!isset($request['delete'])) {
			return;
		}

		BaseSettings::checkFormSecurityTokenRedirectOnError('/settings/oauth', 'settings_oauth');

		$this->database->delete('application-token', ['application-id' => $request['delete'], 'uid' => $this->session->getLocalUserId()]);
		$this->baseUrl->redirect('settings/oauth', true);
	}

	protected function content(array $request = []): string
	{
		parent::content($request);

		$applications = $this->database->selectToArray('application-view', ['id', 'uid', 'name', 'website', 'scopes', 'created_at'], ['uid' => $this->session->getLocalUserId()]);
		foreach ($applications as $key => $row) {
			$applications[$key]['created_at'] = $this->l10n->fullDateTime($row['created_at']);
		}

		$tpl = Renderer::getMarkupTemplate('settings/oauth.tpl');
		return Renderer::replaceMacros($tpl, [
			'$form_security_token' => BaseSettings::getFormSecurityToken('settings_oauth'),
			'$title'               => $this->t('Connected Apps'),
			'$name'                => $this->t('Name'),
			'$website'             => $this->t('Home Page'),
			'$created_at'          => $this->t('Created'),
			'$delete'              => $this->t('Remove authorization'),
			'$no_connected_apps'   => $this->t('You have no connected apps.'),
			'$apps'                => $applications,
			'$subsonic'            => [
				'title'           => $this->t('Subsonic API'),
				'desc'            => $this->t('Apps that support the Subsonic API can play the audio podcasts that you are subscribed to. They need a separate password, your account password isn\'t accepted there.'),
				'disabled'        => $this->t('No password has been created yet, the access is disabled.'),
				'server'          => [$this->t('Server'), (string) $this->baseUrl],
				'username'        => [$this->t('Username'), $this->session->getLocalUserNickname()],
				'password'        => [$this->t('Password'), $this->subsonicPassword->get($this->session->getLocalUserId())],
				'generate'        => $this->t('Create password'),
				'regenerate'      => $this->t('Create new password'),
				'regenerate_hint' => $this->t('The current password stops working.'),
				'delete'          => $this->t('Disable access'),
			],
		]);
	}
}
