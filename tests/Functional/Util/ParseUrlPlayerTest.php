<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Util;

use Friendica\DI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\ParseUrl;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

/**
 * Some video pages only provide their player in the JSON-LD data
 */
class ParseUrlPlayerTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		// The remote server is an IP literal from TEST-NET-2, it needs no DNS entry
		DI::config()->set('system', 'block_private_addresses', false);
	}

	protected function tearDown(): void
	{
		$this->tearDownHandler();

		parent::tearDown();
	}

	public static function dataPlayer(): array
	{
		$type  = '<meta property="og:type" content="video.other">';
		$video = '<script type="application/ld+json">{"@type": "VideoObject", "name": "Video", "embedUrl": "https://198.51.100.1/embed/1"}</script>';

		return [
			'absolute link' => [
				$type . $video,
				['embed' => 'https://198.51.100.1/embed/1', 'width' => 1280, 'height' => 720],
			],
			'relative link' => [
				$type . '<script type="application/ld+json">{"@type": "VideoObject", "embedUrl": "/embed?id=1"}</script>',
				['embed' => 'https://198.51.100.1/embed?id=1', 'width' => 1280, 'height' => 720],
			],
			'provided size' => [
				$type . '<script type="application/ld+json">{"@type": "VideoObject", "embedUrl": "/embed/1", "width": "360", "height": "640"}</script>',
				['embed' => 'https://198.51.100.1/embed/1', 'width' => 360, 'height' => 640],
			],
			'Open Graph is preferred' => [
				$type . '<meta property="og:video" content="https://198.51.100.1/player/1">' . $video,
				['embed' => 'https://198.51.100.1/player/1'],
			],
			'article with a video' => [
				'<meta property="og:type" content="article">' . $video,
				null,
			],
			'article page with its own video' => [
				'<meta property="og:type" content="article"><script type="application/ld+json">{"@type": "VideoObject", "url": "https://198.51.100.1/watch?v=1", "embedUrl": "/embed/1"}</script>',
				['embed' => 'https://198.51.100.1/embed/1', 'width' => 1280, 'height' => 720],
			],
			'news article with the link of the page in the video' => [
				'<meta property="og:type" content="article"><script type="application/ld+json">{"@type": "NewsArticle", "headline": "News"}</script>'
					. '<script type="application/ld+json">{"@type": "VideoObject", "url": "https://198.51.100.1/watch?v=1", "embedUrl": "/embed/1"}</script>',
				null,
			],
			'article with a video of another page' => [
				'<meta property="og:type" content="article"><script type="application/ld+json">{"@type": "VideoObject", "url": "https://198.51.100.1/watch?v=2", "embedUrl": "/embed/2"}</script>',
				null,
			],
			'several videos' => [
				$type . $video . '<script type="application/ld+json">{"@type": "VideoObject", "embedUrl": "/embed/2"}</script>',
				null,
			],
			'page itself' => [
				$type . '<script type="application/ld+json">{"@type": "VideoObject", "embedUrl": "https://198.51.100.1/watch?v=1"}</script>',
				null,
			],
			'no player' => [
				$type . '<script type="application/ld+json">{"@type": "VideoObject", "name": "Video"}</script>',
				null,
			],
		];
	}

	#[DataProvider('dataPlayer')]
	public function testPlayer(string $head, ?array $expected): void
	{
		$html = '<!DOCTYPE html><html><head><title>Video</title>' . $head . '</head><body><p>Video page</p></body></html>';
		$this->httpRequestHandler->setHandler(fn (): PromiseInterface => Create::promiseFor(new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html)));

		$siteinfo = ParseUrl::getSiteinfo('https://198.51.100.1/watch?v=1', 'text/html');

		self::assertSame($expected, $siteinfo['player'] ?? null);
	}

	public function testPageItselfAfterRedirect(): void
	{
		$html = '<!DOCTYPE html><html><head><title>Video</title><meta property="og:type" content="video.episode">'
			. '<script type="application/ld+json">{"@type": "VideoObject", "embedUrl": "https://198.51.100.1/episode/1"}</script></head><body><p>Video page</p></body></html>';
		$this->httpRequestHandler->setHandler(fn (RequestInterface $request): PromiseInterface => Create::promiseFor($request->getUri()->getPath() === '/program/1'
			? new Response(302, ['Location' => 'https://198.51.100.1/episode/1'])
			: new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html)));

		$siteinfo = ParseUrl::getSiteinfo('https://198.51.100.1/program/1', 'text/html');

		self::assertSame('https://198.51.100.1/episode/1', $siteinfo['video'][0]['embed'] ?? null);
		self::assertArrayNotHasKey('player', $siteinfo);
	}

	public function testRedirectedPlayer(): void
	{
		$html = '<!DOCTYPE html><html><head><title>Video</title><meta property="og:type" content="video.other">'
			. '<script type="application/ld+json">{"@type": "VideoObject", "embedUrl": "https://198.51.100.1/embed?id=1"}</script></head><body><p>Video page</p></body></html>';
		$this->httpRequestHandler->setHandler(fn (RequestInterface $request): PromiseInterface => Create::promiseFor($request->getUri()->getPath() === '/embed'
			? new Response(301, ['Location' => 'https://198.51.100.1/embed/?id=1'])
			: new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html)));

		$siteinfo = ParseUrl::getSiteinfo('https://198.51.100.1/watch?v=1', 'text/html');

		self::assertSame('https://198.51.100.1/embed/?id=1', $siteinfo['player']['embed'] ?? null);
	}

	public static function dataConfiguredPlayer(): array
	{
		return [
			'allowed' => [
				'https://198.51.100.1/show/12/episode/abc?autoplay=1',
				200,
				['embed' => 'https://198.51.100.1/embed/abc?show=12', 'width' => 1280, 'height' => 720],
			],
			'locked'     => ['https://198.51.100.1/show/12/episode/abc', 423, null],
			'other page' => ['https://198.51.100.1/about', 200, null],
		];
	}

	#[DataProvider('dataConfiguredPlayer')]
	public function testConfiguredPlayer(string $url, int $status, ?array $expected): void
	{
		DI::config()->set('system', 'video_players', ['~^https://198\.51\.100\.1/show/(?<show>\d+)/episode/(?<id>\w+)~' => 'https://198.51.100.1/embed/{id}?show={show}']);

		self::assertSame($expected, $this->getPlayer($url, $status));
	}

	public static function dataDefaultPlayers(): array
	{
		$embed = 'https://www.ardmediathek.de/embed/Y3JpZDovL3N3ci5kZS9hZXgvbzE';

		return [
			'ARD'                      => ['https://www.ardmediathek.de/video/tatort/im-nebel/swr/Y3JpZDovL3N3ci5kZS9hZXgvbzE', $embed],
			'ARD without title'        => ['https://ardmediathek.de/video/Y3JpZDovL3N3ci5kZS9hZXgvbzE/?toolbarType=default', $embed],
			'ARD page without video'   => ['https://www.ardmediathek.de/sendung/tatort/Y3JpZDovL3N3ci5kZS9hZXgvbzE', null],
			'3sat'                     => ['https://www.3sat.de/film/spielfilm/out-of-sight-100.html', 'https://ngp.3sat.de/miniplayer/embed/3sat/?mediaID=out-of-sight-100'],
			'3sat page without video'  => ['https://www.3sat.de/dokumentation/komplette-reihen-100.html', null],
			'other page with the link' => ['https://198.51.100.1/?url=https://www.ardmediathek.de/video/Y3JpZDovL3N3ci5kZS9hZXgvbzE', null],
		];
	}

	#[DataProvider('dataDefaultPlayers')]
	public function testDefaultPlayers(string $url, ?string $expected): void
	{
		$config = include __DIR__ . '/../../../static/defaults.config.php';
		DI::config()->set('system', 'video_players', $config['system']['video_players']);

		self::assertSame($expected, $this->getPlayer($url)['embed'] ?? null);
	}

	public static function dataCanonicalPage(): array
	{
		$player = '<script type="application/ld+json">{"@type": "VideoObject", "url": "https://198.51.100.1/video/1", "embedUrl": "/embed/1"}</script>';

		return [
			'main page with a player' => ['https://198.51.100.1/video/1', $player, 'https://198.51.100.1/embed/1', true],
			'relative link'           => ['/video/1', $player, 'https://198.51.100.1/embed/1', true],
			'main page without one'   => ['https://198.51.100.1/video/1', '<link rel="canonical" href="https://198.51.100.1/play/1">', null, true],
			'other host'              => ['https://198.51.100.2/video/1', $player, null, false],
			'same page'               => ['https://198.51.100.1/play/1/', $player, null, false],
		];
	}

	#[DataProvider('dataCanonicalPage')]
	public function testCanonicalPage(string $canonical, string $head, ?string $expected, bool $fetched): void
	{
		$paths = [];
		$this->httpRequestHandler->setHandler(function (RequestInterface $request) use ($canonical, $head, &$paths): PromiseInterface {
			$path    = $request->getUri()->getPath();
			$paths[] = $request->getMethod() . ' ' . $path;
			$head    = $path === '/video/1' ? $head : '<link rel="canonical" href="' . $canonical . '">';
			$html    = '<!DOCTYPE html><html><head><title>Page ' . $path . '</title><meta property="og:type" content="article">' . $head . '</head><body><p>Page</p></body></html>';

			return Create::promiseFor(new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html));
		});

		$siteinfo = ParseUrl::getSiteinfo('https://198.51.100.1/play/1?autoplay=1', 'text/html');

		self::assertSame($expected, $siteinfo['player']['embed'] ?? null);
		self::assertSame($expected === null ? 'article' : 'video', $siteinfo['pagetype']);
		self::assertSame('Page /play/1', $siteinfo['title']);
		self::assertSame($fetched ? 1 : 0, array_count_values($paths)['GET /video/1'] ?? 0);
		self::assertSame(1, array_count_values($paths)['GET /play/1']);
	}

	private function getPlayer(string $url, int $status = 200): ?array
	{
		$html = '<!DOCTYPE html><html><head><title>Video</title></head><body><p>Video page</p></body></html>';
		$this->httpRequestHandler->setHandler(fn (RequestInterface $request): PromiseInterface => Create::promiseFor(new Response(
			str_starts_with($request->getUri()->getPath(), '/embed/') ? $status : 200,
			['Content-Type' => 'text/html; charset=utf-8'],
			$html,
		)));

		return ParseUrl::getSiteinfo($url, 'text/html')['player'] ?? null;
	}
}
