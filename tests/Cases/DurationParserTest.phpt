<?php declare(strict_types=1);

namespace SunfoxTests\DateUtils\Cases;

use InvalidArgumentException;
use Sunfox\DateUtils\DurationParser;
use Tester\Assert;
use Tester\Environment;
use Time\Duration;

require __DIR__ . '/../bootstrap.php';

if (PHP_VERSION_ID < 80600) {
	Environment::skip('Time\Duration requires PHP 8.6.');
}

require __DIR__ . '/../../standalone/DurationParser.php';

foreach ([
	['0', 0, '00:00:00'],
	['0m', 0, '00:00:00'],
	['00:00:00', 0, '00:00:00'],
	['1', 3600, '01:00:00'],
	['1.5', 5400, '01:30:00'],
	['1,5h', 5400, '01:30:00'],
	['1h30m', 5400, '01:30:00'],
	[' 1H 30M ', 5400, '01:30:00'],
	['1h30', 5400, '01:30:00'],
	['90m', 5400, '01:30:00'],
	['01:30', 5400, '01:30:00'],
	['2:4:5', 7445, '02:04:05'],
	['12h24m15', 44655, '12:24:15'],
	['12h15s', 43215, '12:00:15'],
	['24.5m', 1470, '00:24:30'],
	['30s', 30, '00:00:30'],
	['25h', 90000, '25:00:00'],
	['100:00:01', 360001, '100:00:01'],
	['1.15h', 4140, '01:09:00'],
	['1m0,125s', 60, '00:01:00.125', 125000000],
	['0.000000001h', 0, '00:00:00.0000036', 3600],
	['00:00:00.000000001', 0, '00:00:00.000000001', 1],
] as $case) {
	[$input, $seconds, $formatted] = $case;
	$duration = DurationParser::parse($input);
	Assert::type(Duration::class, $duration);
	Assert::same($seconds, $duration->seconds);
	Assert::same($case[3] ?? 0, $duration->nanoseconds);
	Assert::same($formatted, DurationParser::format($duration));
	Assert::true($duration == DurationParser::parse($formatted));
}

$total = DurationParser::parse('99:59:59')->add(DurationParser::parse('1s'));
Assert::same('100:00:00', DurationParser::format($total));

foreach ([
	'', ' ', '-1h', 'h', '1h2h', '1m2h', '1:60', '01:99:00', '1:2:60', '1::2',
	'1h:30', '1.2.3', '1h30m extra', '1e3', '1.1234567890s', '9999999999h', str_repeat('9', 100),
] as $invalid) {
	Assert::exception(fn() => DurationParser::parse($invalid), InvalidArgumentException::class);
}

Assert::exception(fn() => DurationParser::format(Duration::fromMinutes(1)->negate()), InvalidArgumentException::class);
