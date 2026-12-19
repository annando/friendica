<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Model\Contact;
use Friendica\Module\Response;
use Friendica\Security\SubsonicPassword;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Unfollows a podcast feed
 *
 * @see https://opensubsonic.github.io/docs/endpoints/deletepodcastchannel/
 */
class DeletePodcastChannel extends BaseSubsonic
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
		$pcid    = Podcast::parseId($this->getRequired($request, 'id'), Podcast::CHANNEL_PREFIX);
		$cid     = $this->podcast->getChannelContactIds($uid)[$pcid] ?? 0;
		$contact = $cid ? Contact::getById($cid) : [];
		if (empty($contact)) {
			$this->error($request, self::ERROR_NOT_FOUND, $this->t('Podcast not found.'));
		}

		try {
			Contact::unfollow($contact);
		} catch (\Exception $e) {
			$this->logger->error('Unfollowing the podcast failed', ['contact' => $cid, 'error' => $e->getMessage()]);
			$this->error($request, self::ERROR_GENERIC, $this->t('The podcast could not be removed.'));
		}

		return [];
	}
}
