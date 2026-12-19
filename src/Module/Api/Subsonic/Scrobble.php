<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\App;
use Friendica\Content\Feed\FeedManager;
use Friendica\Core\L10n;
use Friendica\Module\Response;
use Friendica\Security\SubsonicPassword;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * An episode is marked as seen when it is played, like when it is opened in the web interface.
 * This happens already with the "now playing" notification (submission=false), since some clients only send this for podcasts.
 *
 * @see https://opensubsonic.github.io/docs/endpoints/scrobble/
 */
class Scrobble extends BaseSubsonic
{
	public function __construct(
		private readonly FeedManager $feedManager,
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
		if ($uriId) {
			$this->feedManager->markPostSeen($uid, $uriId);
		}

		return [];
	}
}
