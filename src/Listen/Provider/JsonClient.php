<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Provider;

use Friendica\Listen\Exception\ServiceRefusedException;
use Friendica\Listen\Exception\ServiceUnavailableException;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Network\HTTPClient\Client\HttpClientRequest;

/**
 * Requests to the JSON APIs of the music services
 */
final readonly class JsonClient
{
	private const NOT_FOUND = '404';

	public function __construct(
		private ICanSendHttpRequests $httpClient,
	) {}

	/**
	 * @param string   $url          URL of the request
	 * @param string[] $refusedCodes HTTP codes with which the service refuses the requests permanently, e.g. for invalid credentials
	 * @return ?array Decoded response, null when the requested object doesn't exist
	 * @throws ServiceUnavailableException when the service doesn't answer properly
	 * @throws ServiceRefusedException when the service answers with one of the refused codes
	 */
	public function get(string $url, array $refusedCodes = []): ?array
	{
		$response = $this->httpClient->get($url, HttpClientAccept::JSON, [HttpClientOptions::REQUEST => HttpClientRequest::TRACKINFO]);
		if ($response->getReturnCode() === self::NOT_FOUND) {
			return null;
		}

		if (in_array($response->getReturnCode(), $refusedCodes, true)) {
			throw new ServiceRefusedException(sprintf('Request to %s refused with code %s: %s', $this->withoutQuery($url), $response->getReturnCode(), $this->getErrorMessage((string) $response->getBodyString())));
		}

		if (!$response->isSuccess()) {
			throw new ServiceUnavailableException(sprintf('Request to %s failed with code %s: %s', $this->withoutQuery($url), $response->getReturnCode(), $response->getError()));
		}

		$data = json_decode((string) $response->getBodyString(), true);
		if (!is_array($data)) {
			throw new ServiceUnavailableException(sprintf('Request to %s returned no JSON', $this->withoutQuery($url)));
		}

		return $data;
	}

	/**
	 * The query can contain credentials, so it isn't part of the messages
	 */
	private function withoutQuery(string $url): string
	{
		return explode('?', $url, 2)[0];
	}

	/**
	 * @return string Error message of a Google API response, the raw body otherwise
	 */
	private function getErrorMessage(string $body): string
	{
		$data = json_decode($body, true);

		return is_string($data['error']['message'] ?? null) ? $data['error']['message'] : $body;
	}

	/**
	 * @return bool true if the URL can be fetched
	 */
	public function exists(string $url): bool
	{
		return $this->httpClient->head($url, [HttpClientOptions::REQUEST => HttpClientRequest::TRACKINFO])->isSuccess();
	}
}
