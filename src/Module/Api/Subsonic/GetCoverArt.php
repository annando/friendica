<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Core\System;
use Friendica\Module\Response;
use Friendica\Security\SubsonicPassword;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Redirects to the picture of a channel or an episode
 *
 * @see https://opensubsonic.github.io/docs/endpoints/getcoverart/
 */
class GetCoverArt extends BaseSubsonic
{
	public function __construct(
		private readonly Podcast $podcast,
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
		$url = $this->podcast->getCoverUrl($uid, $this->getRequired($request, 'id'), Podcast::getProxySize((int) ($request['size'] ?? 0)));
		if ($url === '') {
			$this->error($request, self::ERROR_NOT_FOUND, $this->t('Cover art not found.'));
		}

		System::externalRedirect($url);
	}
}
