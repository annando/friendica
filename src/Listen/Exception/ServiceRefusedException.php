<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Exception;

/**
 * A music service refuses the requests, for example because the credentials are invalid or the quota is exceeded
 */
class ServiceRefusedException extends \RuntimeException {}
