<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Exception;

/**
 * A music service can't be reached at the moment or rejects requests, the request should be repeated later
 */
class ServiceUnavailableException extends \RuntimeException {}
