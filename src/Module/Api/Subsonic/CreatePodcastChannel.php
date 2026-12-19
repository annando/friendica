<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Model\Contact;
use Friendica\Module\Response;
use Friendica\Security\SubsonicPassword;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Subscribes to a podcast feed. The feed is shown as a channel when the first poll has detected the audio episodes.
 *
 * @see https://opensubsonic.github.io/docs/endpoints/createpodcastchannel/
 */
class CreatePodcastChannel extends BaseSubsonic
{
	public function __construct(
		Formatter $formatter,
		App\Version $version,
		SubsonicPassword $password,
		L10n $l10n,
		App\BaseURL $baseUrl,
		App\Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($formatter, $version, $password, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function process(int $uid, array $request): array
	{
		$result = Contact::createFromProbeForUser($uid, $this->getRequired($request, 'url'), Protocol::FEED);
		if (!$result['success']) {
			$this->error($request, self::ERROR_GENERIC, $result['message'] ?: $this->t('The podcast could not be added.'));
		}

		return [];
	}
}
