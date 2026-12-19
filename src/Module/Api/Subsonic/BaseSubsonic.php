<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use Friendica\App;
use Friendica\BaseModule;
use Friendica\Core\L10n;
use Friendica\Model\User;
use Friendica\Module\Response;
use Friendica\Security\SubsonicPassword;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Base class for the endpoints of the Subsonic API
 *
 * Only the podcasts are supported. The client authenticates with the nickname and the Subsonic password of the user,
 * either with the password ("p", in plain text or hex encoded with the "enc:" prefix) or with the token ("t" and "s").
 * The account password isn't accepted.
 *
 * @see https://opensubsonic.github.io/docs/api-reference/
 */
abstract class BaseSubsonic extends BaseModule
{
	public const API_VERSION = '1.16.1';

	public const ERROR_GENERIC           = 0;
	public const ERROR_MISSING_PARAMETER = 10;
	public const ERROR_WRONG_CREDENTIALS = 40;
	public const ERROR_AUTH_MECHANISM    = 42;
	public const ERROR_NOT_AUTHORIZED    = 50;
	public const ERROR_NOT_FOUND         = 70;

	// Endpoints that can be called without credentials
	protected const PUBLIC = false;

	public function __construct(
		protected readonly Formatter $formatter,
		private readonly App\Version $version,
		private readonly SubsonicPassword $password,
		L10n $l10n,
		App\BaseURL $baseUrl,
		App\Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		// Web clients call the API from a different origin
		$this->response->setHeader('*', 'Access-Control-Allow-Origin');

		$uid = static::PUBLIC ? 0 : $this->authenticate($request);
		$this->respond($request, $this->process($uid, $request));
	}

	/**
	 * Processes the request
	 *
	 * @param int   $uid     User id, 0 for public endpoints
	 * @param array $request Request parameters
	 *
	 * @return array Content of the "subsonic-response" element besides the status fields
	 */
	abstract protected function process(int $uid, array $request): array;

	/**
	 * Sends the response in the format that the client requested with the "f" parameter
	 *
	 * @param array  $request Request parameters
	 * @param array  $content Content of the "subsonic-response" element besides the status fields
	 * @param string $status  "ok" or "failed"
	 */
	protected function respond(array $request, array $content, string $status = 'ok'): never
	{
		$response = array_merge([
			'status'        => $status,
			'version'       => self::API_VERSION,
			'type'          => 'Friendica',
			'serverVersion' => $this->version->get(),
			'openSubsonic'  => true,
		], $content);

		$format   = $request['f'] ?? 'xml';
		$callback = (string) ($request['callback'] ?? '');

		if ($format === 'jsonp' && preg_match('/^[A-Za-z_$][\w$.]*$/', $callback)) {
			$this->earlyHttpExit($callback . '(' . $this->formatter->toJson($response) . ');', Response::TYPE_JSON, 'application/javascript; charset=utf-8');
		} elseif (in_array($format, ['json', 'jsonp'])) {
			$this->earlyHttpExit($this->formatter->toJson($response), Response::TYPE_JSON, 'application/json; charset=utf-8');
		}

		$this->earlyHttpExit($this->formatter->toXml($response), Response::TYPE_XML, 'text/xml; charset=utf-8');
	}

	/**
	 * Sends an error. Like with the original server the HTTP status is 200.
	 *
	 * @param array  $request Request parameters
	 * @param int    $code    One of the ERROR_* constants
	 * @param string $message Error message for the user
	 */
	protected function error(array $request, int $code, string $message): never
	{
		$this->logger->info('Subsonic API error', ['code' => $code, 'message' => $message, 'command' => $this->args->getCommand(), 'client' => $request['c'] ?? '']);
		$this->respond($request, ['error' => ['code' => $code, 'message' => $message]], 'failed');
	}

	/**
	 * Fetches a required parameter
	 *
	 * @param array  $request Request parameters
	 * @param string $name    Name of the parameter
	 */
	protected function getRequired(array $request, string $name): string
	{
		if (!isset($request[$name]) || !is_string($request[$name]) || ($request[$name] === '')) {
			$this->error($request, self::ERROR_MISSING_PARAMETER, $this->t('Required parameter "%s" is missing.', $name));
		}

		return $request[$name];
	}

	/**
	 * Fetches an optional boolean parameter
	 *
	 * @param array  $request Request parameters
	 * @param string $name    Name of the parameter
	 * @param bool   $default Value when the parameter is missing or invalid
	 */
	protected function getBool(array $request, string $name, bool $default): bool
	{
		if (!isset($request[$name])) {
			return $default;
		}

		return filter_var($request[$name], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
	}

	/**
	 * @return int User id
	 */
	private function authenticate(array $request): int
	{
		if (isset($request['apiKey'])) {
			$this->error($request, self::ERROR_AUTH_MECHANISM, $this->t('API keys are not supported, please use your username and the Subsonic password.'));
		}

		$nickname = $this->getRequired($request, 'u');

		$plain = null;
		if (isset($request['p']) && is_string($request['p'])) {
			$plain = $request['p'];
			if (str_starts_with($plain, 'enc:')) {
				$hex   = substr($plain, 4);
				$plain = (ctype_xdigit($hex) && (strlen($hex) % 2 === 0)) ? (string) hex2bin($hex) : '';
			}
		} elseif (!isset($request['t'])) {
			$this->getRequired($request, 'p');
		}

		try {
			$uid = (int) User::getAuthenticationInfo($nickname)['uid'];
		} catch (\Exception) {
			$uid = 0;
		}

		$token = isset($request['t']) && is_string($request['t']) ? $request['t'] : null;
		$salt  = isset($request['s']) && is_string($request['s']) ? $request['s'] : null;

		if (!$uid || !$this->password->verify($uid, $plain, $token, $salt)) {
			$this->logger->notice('Subsonic API login failed', ['user' => $nickname, 'client' => $request['c'] ?? '', 'agent' => $this->server['HTTP_USER_AGENT'] ?? '']);
			$this->error($request, self::ERROR_WRONG_CREDENTIALS, $this->t('Wrong username or password. The Subsonic password is created in the settings under "Connected apps".'));
		}

		return $uid;
	}
}
