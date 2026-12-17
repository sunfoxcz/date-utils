# DateUtils

**This library is no longer maintained.** There will be no further releases, bug fixes or compatibility updates.
Existing applications can use the examples below to migrate away from `sunfoxcz/date-utils`.

For inputs like `1h30m` or `1,5h`, [download DurationParser.php](https://raw.githubusercontent.com/sunfoxcz/date-utils/master/standalone/DurationParser.php)
or [view the source](standalone/DurationParser.php). This standalone file requires **PHP 8.6+** and has no Composer dependencies.
Copy it into your project and maintain your own copy.

| Old API | Replacement | PHP |
| --- | --- | --- |
| `Time`, `ITime` | [Parse and format user input](#parse-and-format-user-input) | 8.6+ |
| `SpentTime` | [Calculate elapsed time](#calculate-elapsed-time) | 8.6+ |
| `DateTime` | [Create and format dates](#create-and-format-dates) | 8.0+ |
| `DateTime::firstDayOf…()`, `lastDayOf…()` | [Find calendar boundaries](#find-calendar-boundaries) | 8.0+ |
| `DateIntervalFactory` | [Build reports with DatePeriod](#build-reports-with-dateperiod) | 8.2+ |

## Parse and format user input

Save `DurationParser.php` next to the script below. The parser returns a native [`Time\Duration`](https://www.php.net/manual/en/class.time-duration.php).
Use the formatted value when editing a time entry so that saving it again preserves the original seconds.

```php
use Sunfox\DateUtils\DurationParser;

require_once __DIR__ . '/DurationParser.php';

$duration = DurationParser::parse('1h30m');
echo $duration->seconds, PHP_EOL;                          // 5400
echo DurationParser::format($duration), PHP_EOL;           // 01:30:00
echo DurationParser::format(DurationParser::parse('25h')), PHP_EOL; // 25:00:00
```

| Input | Meaning |
| --- | --- |
| `1.5`, `1,5h`, `90m`, `1h30`, `01:30` | 1 hour and 30 minutes. A bare number means hours. |
| `1h 2m 3s`, `1h2m3`, `1:2:3` | 1 hour, 2 minutes and 3 seconds |
| `0`, `0m`, `00:00:00` | Zero elapsed time |
| `0.125s`, `00:00:00,125` | 125 milliseconds |

The parser accepts non-negative durations with up to nine fractional digits. In colon notation, minutes
and seconds must be below 60. Empty input, malformed values, negative durations and overflow throw
`InvalidArgumentException`. Catch it during form validation. If an entry must be positive, check that separately.

## Calculate elapsed time

Use native [`Time\Duration`](https://www.php.net/manual/en/class.time-duration.php) for arithmetic.
For ISO 8601 input such as `PT1H30M`, PHP provides its own parser.

```php
use Time\Duration;

$entry = Duration::fromIso8601DurationString('PT1H30M');
$total = $entry->add(Duration::fromMinutes(15));

echo $total->seconds, PHP_EOL; // 6300
$seconds = $total->seconds + $total->nanoseconds / 1_000_000_000;
$minutes = round($seconds / 60, 2);   // 105
$hours = round($seconds / 3600, 2);   // 1.75
```

For non-negative entries, `$entry->seconds` gives the whole seconds previously returned by
`Time::getSeconds()` or `SpentTime::getTotalSeconds()`. The old `SpentTime::getSeconds()` returned
only the seconds component, equivalent to `$entry->seconds % 60`. Replace `SpentTime::isZero()`
with `$entry == Duration::fromSeconds(0)`. Use rounded values such as `$hours . 'h'` only for display.

When migrating a billing form, keep the rounding order explicit. The following example preserves
`Time::getHours(2)` before multiplication and checks that the value fits an existing `CHAR(8)` column.
The example uses the standalone parser loaded above.

```php
$entry = DurationParser::parse('1h20m');
if ($entry->seconds >= 100 * 3600 || $entry->nanoseconds !== 0) {
    throw new InvalidArgumentException('Expected whole seconds up to 99:59:59.');
}

$stored = DurationParser::format($entry); // 01:20:00
$hourlyRate = 900;
$price = round($hourlyRate * round($entry->seconds / 3600, 2), 2); // 1197
```

Keep the storage constraint on individual rows. Totals can exceed 99 hours.
If a database type or entity still expects `SpentTime`, update both sides of the conversion before removing the package.
On PHP 8.5 and earlier, whole seconds stored as integers also work for adding and comparing durations.

## Create and format dates

Replace imports and type declarations for `Sunfox\DateUtils\DateTime` with [`DateTimeImmutable`](https://www.php.net/manual/en/class.datetimeimmutable.php).
Use `DateTimeInterface` for parameters that also accept mutable dates.

```php
$now = new DateTimeImmutable();
$date = new DateTimeImmutable('today +14 days');
$copy = DateTimeImmutable::createFromInterface($date);
$epoch = $now->setTimestamp(0);
$inOneMinute = $now->modify('+60 seconds');

$text = $date->format('Y-m-d H:i:s');                 // Former (string) $date
$json = json_encode($date->format(DateTimeInterface::ATOM), JSON_THROW_ON_ERROR);
```

The old `from()` treated numeric values up to 31,557,600 as offsets from now, including zero and negative
timestamps. Choose an absolute timestamp or a relative offset explicitly. On PHP 8.4+,
[`DateTimeImmutable::createFromTimestamp()`](https://www.php.net/manual/en/datetimeimmutable.createfromtimestamp.php)
also accepts fractional seconds and returns a date in UTC.

For `fromParts()` and `createFromFormat()`, check for invalid dates that PHP would otherwise normalize.

```php
$input = sprintf('%04d-%02d-%02d %02d:%02d:%02d.%06d', 2024, 2, 29, 9, 30, 0, 123456);
$date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $input);
$errors = DateTimeImmutable::getLastErrors();
if ($date === false || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
    throw new InvalidArgumentException('Invalid date or time.');
}
```

## Find calendar boundaries

Start at midnight in the input timezone. These end dates denote the **start** of the last day.
For queries over timestamps, use an exclusive upper bound such as the start of the next month.

```php
$date = new DateTimeImmutable('2024-02-15 14:30', new DateTimeZone('Europe/Prague'));
$day = $date->setTime(0, 0);
$year = (int) $day->format('Y');

$weekStart = $day->modify('monday this week');
$weekEnd = $day->modify('sunday this week');
$monthStart = $day->modify('first day of this month');
$monthEnd = $day->modify('last day of this month');
$yearStart = $day->setDate($year, 1, 1);
$yearEnd = $day->setDate($year, 12, 31);

$firstMonth = 1 + 3 * intdiv((int) $day->format('n') - 1, 3);
$quarterStart = $day->setDate($year, $firstMonth, 1);
$quarterEnd = $quarterStart->modify('+3 months')->modify('-1 day');
```

For calendar calculations, replace fixed `DAY`, `WEEK`, `MONTH` and `YEAR` constants with relative
dates or `DateInterval`. Calendar days can vary in length across daylight saving changes.

## Build reports with DatePeriod

For monthly reports, start on the first day of the month. Adding a month to January 31 can skip February.
[`DatePeriod::INCLUDE_END_DATE`](https://www.php.net/manual/en/dateperiod.construct.php) includes the end date
when it falls on a step, matching the old factory's loop.

```php
$start = new DateTimeImmutable('2025-01-31');
$end = new DateTimeImmutable('2025-12-31');
$first = $start->modify('first day of this month')->setTime(0, 0);
$step = 1;
if ($step < 1) {
    throw new InvalidArgumentException('The step must be positive.');
}

$months = [];
$period = new DatePeriod($first, new DateInterval("P{$step}M"), $end, DatePeriod::INCLUDE_END_DATE);
foreach ($period as $month) {
    $months[$month->format('Ym')] = (object) [
        'date' => $month,
        'incomes' => [],
        'expenses' => [],
    ];
}
```

For other reports, choose the appropriate starting date, interval and key.
Use the ISO week-year `o` with `W` to avoid overwriting a week around New Year.

| Period | Interval | Key format |
| --- | --- | --- |
| Day | `P1D` | `Ymd` |
| Week | `P1W` | `oW` |
| Month | `P1M` | `Ym` |
| Year | `P1Y` | `Y` |

## License

[MIT](LICENSE.md), including the standalone parser.
