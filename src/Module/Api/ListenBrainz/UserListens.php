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
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Listens of a user, newest first
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/core.html#get--1-user-(user_name)-listens
 */
class UserListens extends BaseListenBrainz
{
	private const DEFAULT_COUNT = 25;
	private const MAX_COUNT     = 1000;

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

		$count = (int) ($request['count'] ?? self::DEFAULT_COUNT);
		if (($count < 0) || ($count > self::MAX_COUNT)) {
			$this->error(400, $this->t('The count has to be between 0 and %d.', self::MAX_COUNT));
		}

		$before = isset($request['max_ts']) ? DateTimeFormat::utc('@' . (int) $request['max_ts']) : null;
		$after  = isset($request['min_ts']) ? DateTimeFormat::utc('@' . (int) $request['min_ts']) : null;

		$authorId = (int) Contact::getPublicIdByUserId($owner['uid']);
		$listens  = $this->listenRepository->getListens($authorId, $before, $after, $count);
		$timespan = $this->listenRepository->getTimespan($authorId);

		$this->earlyJsonExit(['payload' => [
			'count'            => count($listens),
			'latest_listen_ts' => $timespan['latest'] !== null ? $this->getTimestamp($timespan['latest']) : null,
			'oldest_listen_ts' => $timespan['oldest'] !== null ? $this->getTimestamp($timespan['oldest']) : null,
			'user_id'          => $owner['nickname'],
			'listens'          => array_map(fn (array $listen): array => [
				'inserted_at'    => $this->getTimestamp($listen['received']),
				'listened_at'    => $this->getTimestamp($listen['created']),
				'user_name'      => $owner['nickname'],
				'recording_msid' => $this->getRecordingMsid($listen['hash']),
				'track_metadata' => $this->getTrackMetadata($listen),
			], $listens),
		]]);
	}
}
