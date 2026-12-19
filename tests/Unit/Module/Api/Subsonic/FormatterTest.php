<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Module\Api\Subsonic;

use Friendica\Module\Api\Subsonic\Formatter;
use PHPUnit\Framework\TestCase;

class FormatterTest extends TestCase
{
	private const RESPONSE = [
		'status'   => 'ok',
		'version'  => '1.16.1',
		'podcasts' => [
			'channel' => [
				['id' => 'pc-1', 'title' => 'Tom & Jerry', 'episode' => [['id' => 'ep-2', 'isDir' => false, 'duration' => 60]]],
				['id' => 'pc-3', 'description' => null],
			],
		],
		'musicFolders'           => [],
		'openSubsonicExtensions' => [['name' => 'formPost', 'versions' => [1, 2]]],
	];

	public function testToXml(): void
	{
		$expected = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<subsonic-response status="ok" version="1.16.1" xmlns="http://subsonic.org/restapi">'
			. '<podcasts>'
			. '<channel id="pc-1" title="Tom &amp; Jerry"><episode id="ep-2" isDir="false" duration="60"/></channel>'
			. '<channel id="pc-3"/>'
			. '</podcasts>'
			. '<musicFolders/>'
			. '<openSubsonicExtensions name="formPost"><versions>1</versions><versions>2</versions></openSubsonicExtensions>'
			. '</subsonic-response>' . "\n";

		self::assertSame($expected, (new Formatter())->toXml(self::RESPONSE));
	}

	public function testToJson(): void
	{
		$expected = '{"subsonic-response":{"status":"ok","version":"1.16.1","podcasts":{"channel":['
			. '{"id":"pc-1","title":"Tom & Jerry","episode":[{"id":"ep-2","isDir":false,"duration":60}]},'
			. '{"id":"pc-3"}]},'
			. '"musicFolders":{},'
			. '"openSubsonicExtensions":[{"name":"formPost","versions":[1,2]}]}}';

		self::assertSame($expected, (new Formatter())->toJson(self::RESPONSE));
	}
}
