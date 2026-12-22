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
use Friendica\Listen\Enum\ListenType;
use Friendica\Listen\ListenBrainzParser;
use Friendica\Listen\PlayingNow;
use Friendica\Listen\Repository\Listen;
use Friendica\Listen\Scrobble;
use Friendica\Listen\ScrobbleToken;
use Friendica\Model\Contact;
use Friendica\Model\ItemURI;
use Friendica\Module\Response;
use Friendica\Protocol\ActivityPub\ListenTransmitter;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Profiler;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Stores the listens that a scrobbler client submits, single listens are sent to the followers
 *
 * Imported listens are only stored, so that the followers don't get flooded with old listens.
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/core.html#post--1-submit-listens
 */
class SubmitListens extends BaseListenBrainz
{
	public function __construct(
		private readonly ListenBrainzParser $parser,
		private readonly Listen $listenRepository,
		private readonly ListenTransmitter $listenTransmitter,
		private readonly ClockInterface $clock,
		private readonly PlayingNow $playingNow,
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

	protected function post(array $request = []): never
	{
		$owner = $this->getOwner($this->getToken());
		if (empty($owner)) {
			$this->error(401, $this->t('Invalid authorization token.'));
		}

		$type = ListenType::tryFrom((string) ($request['listen_type'] ?? ''));
		if ($type === null) {
			$this->error(400, $this->t('The listen type has to be "single", "playing_now" or "import".'));
		}

		try {
			$scrobbles = $this->parser->parse($type, $request['payload'] ?? null, $this->clock->now()->getTimestamp());
		} catch (InvalidArgumentException $e) {
			$this->logger->info('Invalid listen submission', ['uid' => $owner['uid'], 'type' => $type->value, 'error' => $e->getMessage(), 'agent' => $this->server['HTTP_USER_AGENT'] ?? '']);
			$this->error(400, $e->getMessage());
		}

		// The currently playing track is only kept until it should have ended
		if ($type === ListenType::PlayingNow) {
			$this->playingNow->set($owner['uid'], $scrobbles[0]->track);
			$this->earlyJsonExit($this->getResponse($request, $scrobbles));
		}

		$authorId = (int) Contact::getPublicIdByUserId($owner['uid']);
		$stored   = 0;
		foreach ($scrobbles as $scrobble) {
			$id = $this->getId($owner['uid'], $scrobble);
			if (!$this->listenRepository->insert(ItemURI::getIdByURI($id), $authorId, $scrobble->track, DateTimeFormat::utc('@' . $scrobble->listenedAt))) {
				continue;
			}

			++$stored;
			if ($type === ListenType::Single) {
				$this->listenTransmitter->send($owner['uid'], $this->listenTransmitter->createActivity($owner, $id, $scrobble));
			}
		}

		$this->logger->info('Listens submitted', ['uid' => $owner['uid'], 'type' => $type->value, 'listens' => count($scrobbles), 'stored' => $stored, 'agent' => $this->server['HTTP_USER_AGENT'] ?? '']);
		$this->earlyJsonExit($this->getResponse($request, $scrobbles));
	}

	/**
	 * Like at ListenBrainz, the id of the track is only returned on request and when a single track is submitted
	 *
	 * @param Scrobble[] $scrobbles
	 */
	private function getResponse(array $request, array $scrobbles): array
	{
		if (empty($request['return_msid']) || (count($scrobbles) !== 1)) {
			return ['status' => 'ok'];
		}

		return ['status' => 'ok', 'recording_msid' => $this->getRecordingMsid($scrobbles[0]->track->hash())];
	}

	/**
	 * The id is derived from the listen, so that a listen that is submitted again isn't stored twice
	 */
	private function getId(int $uid, Scrobble $scrobble): string
	{
		return $this->baseUrl . '/activity/' . substr(hash('sha256', $uid . "\n" . $scrobble->listenedAt . "\n" . $scrobble->track->hash()), 0, 32);
	}
}
