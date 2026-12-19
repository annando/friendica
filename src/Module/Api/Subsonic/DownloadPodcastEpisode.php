<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Module\Response;
use Friendica\Security\SubsonicPassword;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Every episode can be played directly, so there is nothing to download to the server
 *
 * @see https://opensubsonic.github.io/docs/endpoints/downloadpodcastepisode/
 */
class DownloadPodcastEpisode extends BaseSubsonic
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
		$uriId = Podcast::parseId($this->getRequired($request, 'id'), Podcast::EPISODE_PREFIX);
		if (!$uriId || !$this->podcast->getEpisode($uid, $uriId)) {
			$this->error($request, self::ERROR_NOT_FOUND, $this->t('Episode not found.'));
		}

		return [];
	}
}
