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
 * The play queue isn't stored, the playback position of an episode is kept in its bookmark.
 * The current episode is marked as seen, since some clients (e.g. DSub) don't scrobble by default.
 *
 * @see https://opensubsonic.github.io/docs/endpoints/saveplayqueue/
 */
class SavePlayQueue extends BaseSubsonic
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
		$uriId = Podcast::parseId((string) ($request['current'] ?? ''), Podcast::EPISODE_PREFIX);
		if ($uriId) {
			$this->feedManager->markPostSeen($uid, $uriId);
		}

		return [];
	}
}
