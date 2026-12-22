<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Listen\Provider\JsonClient;
use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;

/**
 * Answers the requests to the music services with the recorded responses in tests/Fixtures/listen
 */
trait MusicServiceResponses
{
	/**
	 * Status of a service that rejects the request
	 */
	private const UNAVAILABLE = 503;

	/**
	 * @var string[] Requested URLs
	 */
	private array $requests = [];

	/**
	 * @param array<string, string|int|null> $responses Fixture file name, null for "not found", or self::UNAVAILABLE,
	 *                                                  indexed by the start of the URL. The longest matching start is taken.
	 */
	private function createJsonClient(array $responses): JsonClient
	{
		uksort($responses, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

		$httpClient = $this->createMock(ICanSendHttpRequests::class);
		$httpClient->method('get')->willReturnCallback(function (string $url) use ($responses): ICanHandleHttpResponses {
			$this->requests[] = $url;
			foreach ($responses as $start => $response) {
				if (str_starts_with($url, $start)) {
					return match (true) {
						$response === null              => $this->createResponse('404', ''),
						$response === self::UNAVAILABLE => $this->createResponse((string) self::UNAVAILABLE, ''),
						default                         => $this->createResponse('200', (string) file_get_contents(__DIR__ . '/../../Fixtures/listen/' . $response)),
					};
				}
			}
			self::fail('Unexpected request to ' . $url);
		});

		return new JsonClient($httpClient);
	}

	private function createResponse(string $code, string $body): ICanHandleHttpResponses
	{
		$response = $this->createMock(ICanHandleHttpResponses::class);
		$response->method('getReturnCode')->willReturn($code);
		$response->method('isSuccess')->willReturn($code === '200');
		$response->method('getBodyString')->willReturn($body);
		$response->method('getError')->willReturn('');

		return $response;
	}
}
