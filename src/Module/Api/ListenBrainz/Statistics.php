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
use Friendica\Listen\Enum\StatisticRange;
use Friendica\Listen\Enum\StatisticType;
use Friendica\Listen\Repository\Listen;
use Friendica\Listen\ScrobbleToken;
use Friendica\Model\Contact;
use Friendica\Module\Response;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Profiler;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Most played artists, releases or recordings of a user
 *
 * The statistics are calculated on request, ListenBrainz calculates them regularly in the background.
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/statistics.html
 */
class Statistics extends BaseListenBrainz
{
	private const DEFAULT_COUNT = 25;
	private const MAX_COUNT     = 100;

	public function __construct(
		private readonly Listen $listenRepository,
		private readonly ClockInterface $clock,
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
		$type  = StatisticType::from($this->parameters['type']);

		$range = StatisticRange::tryFrom((string) ($request['range'] ?? StatisticRange::AllTime->value));
		if ($range === null) {
			$this->error(400, $this->t('The range "%s" is not supported.', (string) $request['range']));
		}

		$count  = (int) ($request['count'] ?? self::DEFAULT_COUNT);
		$offset = (int) ($request['offset'] ?? 0);
		if (($count < 0) || ($count > self::MAX_COUNT) || ($offset < 0)) {
			$this->error(400, $this->t('The count has to be between 0 and %d.', self::MAX_COUNT));
		}

		$now         = $this->clock->now();
		[$from, $to] = $range->getTimespan($now);
		$authorId    = (int) Contact::getPublicIdByUserId($owner['uid']);
		$fromDate    = DateTimeFormat::utc('@' . $from->getTimestamp());
		$toDate      = DateTimeFormat::utc('@' . $to->getTimestamp());

		$entries = array_map(fn (array $entry): array => array_filter([
			'artist_name'  => $entry['artist'],
			'release_name' => $entry['album'] ?: null,
			'track_name'   => $entry['title'],
			'listen_count' => $entry['count'],
		] + ($type !== StatisticType::Artists ? $this->getCoverIds($entry['album-image']) : []), fn ($value): bool => $value !== null), $this->listenRepository->getTop($authorId, $type, $fromDate, $toDate, $offset, $count));

		$this->earlyJsonExit(['payload' => [
			$type->value                                   => $entries,
			'total_' . rtrim($type->value, 's') . '_count' => $this->listenRepository->countTop($authorId, $type, $fromDate, $toDate),
			'count'                                        => count($entries),
			'offset'                                       => $offset,
			'range'                                        => $range->value,
			'from_ts'                                      => $from->getTimestamp(),
			'to_ts'                                        => $to->getTimestamp(),
			'last_updated'                                 => $now->getTimestamp(),
			'user_id'                                      => $owner['nickname'],
		]]);
	}
}
