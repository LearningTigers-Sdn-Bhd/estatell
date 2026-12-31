<?php

use App\Services\Packages\TripShareSplit;
use Brick\Math\BigDecimal;

test('an amount is shared by what each part owes and always adds up', function (string $amount, array $owed, int $main, array $expected) {
    $shares = (new TripShareSplit)->shares(BigDecimal::of($amount), array_map(BigDecimal::of(...), $owed), $main);

    expect(array_map(strval(...), $shares))->toBe($expected);
})->with([
    'a part payment, one part owes nothing' => ['800.00', ['200.00', '1400.00', '0.00'], 0, ['100.00', '700.00', '0.00']],
    'the cents left go to the main part' => ['100.00', ['10.00', '100.00', '100.00'], 1, ['4.76', '47.63', '47.61']],
    'the cents left go to the largest part when the main owes nothing' => ['100.00', ['0.00', '100.00', '200.00'], 0, ['0.00', '33.33', '66.67']],
    'one cent' => ['0.01', ['200.00', '1400.00'], 0, ['0.01', '0.00']],
    'everything owed' => ['1600.00', ['200.00', '1400.00'], 0, ['200.00', '1400.00']],
    'more than everything owed' => ['1650.00', ['200.00', '1400.00'], 0, ['250.00', '1400.00']],
    'nothing owed anywhere' => ['50.00', ['0.00', '0.00'], 1, ['0.00', '50.00']],
]);

test('a capped split never takes more from a part than it has', function (string $amount, array $left, array $expected) {
    $shares = (new TripShareSplit)->capped(BigDecimal::of($amount), array_map(BigDecimal::of(...), $left), 0);

    expect(array_map(strval(...), $shares))->toBe($expected);
})->with([
    'everything that is left' => ['800.00', ['100.00', '700.00'], ['100.00', '700.00']],
    'a part of it' => ['80.01', ['100.00', '700.00'], ['10.01', '70.00']],
    'rounding cents that do not fit in the main part' => ['299.99', ['0.01', '100.00', '100.00', '100.00'], ['0.01', '100.00', '99.99', '99.99']],
    'a main part with nothing left' => ['50.00', ['0.00', '700.00'], ['0.00', '50.00']],
]);
