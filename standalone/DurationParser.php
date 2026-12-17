<?php declare(strict_types=1);

/*
 * MIT License
 *
 * Copyright (c) 2015 Tomas Jacik <tomas.jacik@sunfox.cz>
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
 * THE SOFTWARE.
 */

namespace Sunfox\DateUtils;

use InvalidArgumentException;
use Time\Duration;
use Time\TimeException;

/** Standalone parser for non-negative elapsed time. Requires PHP 8.6+. */
final class DurationParser
{
	/**
	 * Accepts hours, H:M[:S] or ordered h/m/s units. The last unit may be omitted.
	 * @throws InvalidArgumentException for malformed or out-of-range durations.
	 */
	public static function parse(string $input): Duration
	{
		$value = str_replace(',', '.', trim($input, " \t\r\n"));
		if (str_contains($value, ':')) {
			$pattern = '~\A(\d+):([0-5]?\d)(?::([0-5]?\d(?:\.\d{1,9})?))?\z~';
		} else {
			// A bare number fills the next available unit, starting with hours.
			$number = '\d+(?:\.\d{1,9})?';
			$pattern = "~\A
				(?:($number)(?:h[ \t]*|\z))?
				(?:($number)(?:m[ \t]*|\z))?
				(?:($number)s?)?
			\z~ix";
		}

		if ($value === '' || !preg_match($pattern, $value, $parts, PREG_UNMATCHED_AS_NULL)) {
			throw new InvalidArgumentException('Expected a duration such as 1.5h, 1h30m or 01:30:00.');
		}

		[, $hours, $minutes, $seconds] = $parts;
		try {
			return self::amount($hours ?? '0')->multiplyBy(3600)
				->add(self::amount($minutes ?? '0')->multiplyBy(60))
				->add(self::amount($seconds ?? '0'));
		} catch (TimeException $e) {
			throw new InvalidArgumentException('Duration exceeds the supported range.', previous: $e);
		}
	}

	/** Formats total hours without wrapping at midnight or dropping fractional seconds. */
	public static function format(Duration $duration): string
	{
		if ($duration->negative) {
			throw new InvalidArgumentException('Expected a non-negative duration.');
		}

		$seconds = $duration->seconds;
		$time = sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
		return $duration->nanoseconds === 0
			? $time
			: $time . rtrim(sprintf('.%09d', $duration->nanoseconds), '0');
	}

	// Scale decimal units using Duration arithmetic to avoid floating-point rounding.
	private static function amount(string $number): Duration
	{
		[$whole, $fraction] = array_pad(explode('.', $number, 2), 2, '');
		if ($whole > PHP_INT_MAX) {
			throw new InvalidArgumentException('Duration exceeds the supported range.');
		}

		return Duration::fromSeconds((int) $whole, (int) str_pad($fraction, 9, '0'));
	}
}
