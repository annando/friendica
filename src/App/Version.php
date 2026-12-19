<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\App;

/**
 * The version from the VERSION file, the single source of the Friendica version
 */
final class Version
{
	private ?string $version = null;

	public function get(): string
	{
		if ($this->version === null) {
			$version = file_get_contents(dirname(__DIR__, 2) . '/VERSION');
			if ($version === false) {
				throw new \RuntimeException('The VERSION file is not readable');
			}
			$this->version = trim($version);
		}

		return $this->version;
	}
}
