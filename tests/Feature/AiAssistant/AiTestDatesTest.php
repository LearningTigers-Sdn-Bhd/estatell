<?php

use App\Services\AiAssistant\AiTestDates;
use Carbon\CarbonImmutable;

it('writes each date token', function (string $today, string $text, string $expected) {
    expect(app(AiTestDates::class)->expand($text, CarbonImmutable::parse($today)))->toBe($expected);
})->with([
    'a full date' => ['2026-10-14', 'Arrive {in 19 days}.', 'Arrive 2 November 2026.'],
    'no year' => ['2026-10-14', '{in 29 days:no-year}', '12 November'],
    'short' => ['2026-10-14', '{in 52 days:short}', '5 dec'],
    'the day only' => ['2026-10-14', '{in 19 days:day}', '2'],
    'the month only' => ['2026-10-14', 'Early {in 19 days:month}', 'Early November'],
    'the year only' => ['2026-12-16', '{in 52 days:year}', '2027'],
    'chinese' => ['2026-10-14', '{in 19 days:zh}入住', '2026年11月2号入住'],
    'a range' => ['2026-10-14', 'from {in 19 to 21 days} for 2', 'from 2 to 4 November 2026 for 2'],
    'a range with no year' => ['2026-10-14', '{in 29 to 31 days:no-year}', '12 to 14 November'],
    'a short range' => ['2026-10-14', '{in 52 to 55 days:short}', '5-8 dec'],
    'a range over a month end' => ['2027-01-12', '{in 19 to 21 days}', '31 January to 2 February 2027'],
    'a short range over a month end' => ['2027-01-12', '{in 19 to 21 days:short}', '31 jan-2 feb'],
    'a range over a year end' => ['2026-12-11', '{in 19 to 22 days}', '30 December 2026 to 2 January 2027'],
    'a range with no year over a year end' => ['2026-12-11', '{in 19 to 22 days:no-year}', '30 December to 2 January'],
    'two tokens' => ['2026-10-14', '{in 19 days} hingga {in 21 days}', '2 November 2026 hingga 4 November 2026'],
    'an unknown form' => ['2026-10-14', '{in 19 days:long}', '{in 19 days:long}'],
    'a range in a form for one day' => ['2026-10-14', '{in 19 to 21 days:zh}', '{in 19 to 21 days:zh}'],
    'a range that goes back' => ['2026-10-14', '{in 21 to 19 days}', '{in 21 to 19 days}'],
    'no token' => ['2026-10-14', 'Is {this} free?', 'Is {this} free?'],
]);
