<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\ListenBrainz;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\Core\L10n;
use Friendica\Listen\Repository\Listen;
use Friendica\Listen\ScrobbleToken;
use Friendica\Model\Contact;
use Friendica\Module\Response;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Number of listens of a user
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/core.html#get--1-user-(user_name)-listen-count
 */
class ListenCount extends BaseListenBrainz
{
	public function __construct(
		private readonly Listen $listenRepository,
		ScrobbleToken $scrobbleToken,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($scrobbleToken, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = []): never
	{
		$owner = $this->getUser();

		$this->earlyJsonExit(['payload' => ['count' => $this->listenRepository->countListens((int) Contact::getPublicIdByUserId($owner['uid']))]]);
	}
}
