<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Provider;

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
	 * @param string $url URL of the request
	 * @return ?array Decoded response, null when the requested object doesn't exist
	 * @throws ServiceUnavailableException when the service doesn't answer properly
	 */
	public function get(string $url): ?array
	{
		$response = $this->httpClient->get($url, HttpClientAccept::JSON, [HttpClientOptions::REQUEST => HttpClientRequest::TRACKINFO]);
		if ($response->getReturnCode() === self::NOT_FOUND) {
			return null;
		}

		if (!$response->isSuccess()) {
			throw new ServiceUnavailableException(sprintf('Request to %s failed with code %s: %s', $url, $response->getReturnCode(), $response->getError()));
		}

		$data = json_decode((string) $response->getBodyString(), true);
		if (!is_array($data)) {
			throw new ServiceUnavailableException(sprintf('Request to %s returned no JSON', $url));
		}

		return $data;
	}
}
