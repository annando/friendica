<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Listen\Enum;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Time span of the statistics of the ListenBrainz API
 *
 * The ranges without "this_" are the last complete week, month, quarter, half year or year.
 *
 * @see https://listenbrainz.readthedocs.io/en/latest/users/api/statistics.html
 */
enum StatisticRange: string
{
	case ThisWeek   = 'this_week';
	case ThisMonth  = 'this_month';
	case ThisYear   = 'this_year';
	case Week       = 'week';
	case Month      = 'month';
	case Quarter    = 'quarter';
	case HalfYearly = 'half_yearly';
	case Year       = 'year';
	case AllTime    = 'all_time';

	/**
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable} Start and end of the time span, the end isn't included
	 */
	public function getTimespan(DateTimeImmutable $now): array
	{
		$now      = $now->setTimezone(new DateTimeZone('UTC'));
		$week     = $now->modify('monday this week')->setTime(0, 0);
		$month    = $now->modify('first day of this month')->setTime(0, 0);
		$year     = $now->setDate((int) $now->format('Y'), 1, 1)->setTime(0, 0);
		$quarter  = $year->modify('+' . (intdiv((int) $now->format('n') - 1, 3) * 3) . ' months');
		$halfYear = $year->modify('+' . (intdiv((int) $now->format('n') - 1, 6) * 6) . ' months');

		return match ($this) {
			self::ThisWeek   => [$week, $now],
			self::ThisMonth  => [$month, $now],
			self::ThisYear   => [$year, $now],
			self::Week       => [$week->modify('-1 week'), $week],
			self::Month      => [$month->modify('-1 month'), $month],
			self::Quarter    => [$quarter->modify('-3 months'), $quarter],
			self::HalfYearly => [$halfYear->modify('-6 months'), $halfYear],
			self::Year       => [$year->modify('-1 year'), $year],
			self::AllTime    => [new DateTimeImmutable('@0'), $now],
		};
	}
}
