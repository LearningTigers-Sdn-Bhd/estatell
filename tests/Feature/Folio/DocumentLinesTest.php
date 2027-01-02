<?php

use App\Enums\TransactionKind;
use App\Models\PrintSetting;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentLineOptions;
use App\Services\Folio\DocumentLines;
use App\Services\Folio\DocumentRow;
use App\Services\Folio\DocumentRowSource;
use App\Services\Folio\DocumentRowTax;
use Carbon\CarbonImmutable;

function documentRow(TransactionKind $kind, string $description, string $date, string $amount, ?int $unitId = null, ?int $lineId = null, ?int $reversalOfId = null, ?string $unitAmount = null, bool $nightly = false): DocumentRow
{
    return new DocumentRow($kind, $description, CarbonImmutable::parse($date), 1, $unitAmount ?? $amount, $amount, $unitId, $unitId === null ? null : "Unit {$unitId}", $lineId, $reversalOfId, $nightly);
}

function room(string $date, string $amount = '250.00', int $unit = 1, ?int $lineId = null): DocumentRow
{
    return documentRow(TransactionKind::Charge, 'Room', $date, $amount, $unit, $lineId, nightly: true);
}

function printSettings(array $attributes = []): PrintSetting
{
    return new PrintSetting(['show_unit_on_lines' => true, 'nightly_breakdown' => false, 'tax_breakdown' => true, 'show_amount_in_words' => false, 'combine_price_parts' => false, ...$attributes]);
}

function group(array $rows, array $settings = []): DocumentLineGroups
{
    return app(DocumentLines::class)->group($rows, DocumentLineOptions::forInvoices(printSettings($settings)));
}

test('a line and its reversal are dropped together and a transfer shows once', function () {
    $groups = group([
        room('2026-10-12', lineId: 1),
        documentRow(TransactionKind::Charge, 'Room', '2026-10-12', '-250.00', 1, 2, 1),
        documentRow(TransactionKind::Charge, 'Room', '2026-10-12', '250.00', 1, 3),
        documentRow(TransactionKind::Charge, 'Minibar', '2026-10-13', '40.00', 1, 4),
    ]);

    expect($groups->groups)->toHaveCount(1)
        ->and(collect($groups->groups[0]->rows)->map->text()->all())->toBe(['Room', 'Minibar'])
        ->and($groups->total)->toBe('290.00');
});

test('payments are dropped', function () {
    $groups = group([
        room('2026-10-12'),
        documentRow(TransactionKind::Payment, 'Cash', '2026-10-12', '-100.00'),
    ]);

    expect($groups->total)->toBe('250.00')
        ->and($groups->groups[0]->rows)->toHaveCount(1);
});

test('lines with no unit come last under Other charges', function () {
    $groups = group([
        documentRow(TransactionKind::Charge, 'Late fee', '2026-10-11', '20.00'),
        room('2026-10-12', unit: 2),
        room('2026-10-12', unit: 1),
    ]);

    expect(collect($groups->groups)->map->heading->all())->toBe(['Unit 2', 'Unit 1', 'Other charges']);
});

test('without the unit switch the lines are one list by date', function () {
    $groups = group([
        room('2026-10-13', unit: 2),
        documentRow(TransactionKind::Charge, 'Late fee', '2026-10-11', '20.00'),
        room('2026-10-12', unit: 1),
    ], ['show_unit_on_lines' => false]);

    expect($groups->groups)->toHaveCount(1)
        ->and($groups->groups[0]->heading)->toBeNull()
        ->and(collect($groups->groups[0]->rows)->map(fn ($row) => $row->dateFrom->toDateString())->all())->toBe(['2026-10-11', '2026-10-12', '2026-10-13']);
});

test('equal nights merge into one row with a date range', function () {
    $row = group([room('2026-10-12'), room('2026-10-13'), room('2026-10-14')])->groups[0]->rows[0];

    expect($row->text())->toBe('Room, 3 nights × 250.00')
        ->and($row->amount)->toBe('750.00')
        ->and($row->dateFrom->toDateString())->toBe('2026-10-12')
        ->and($row->dateTo->toDateString())->toBe('2026-10-14');
});

test('the price of merged nights has a thousands separator, as the amounts do', function () {
    $row = group([room('2026-10-12', '3589.00'), room('2026-10-13', '3589.00')])->groups[0]->rows[0];

    expect($row->text())->toBe('Room, 2 nights × 3,589.00')
        ->and($row->unitAmount)->toBe('3589.00');
});

test('a price change or a date gap starts a new row', function () {
    $rows = group([
        room('2026-10-12'), room('2026-10-13'), room('2026-10-14', '300.00'), room('2026-10-16', '300.00'),
    ])->groups[0]->rows;

    expect(collect($rows)->map->text()->all())->toBe(['Room, 2 nights × 250.00', 'Room', 'Room']);
});

test('the nightly breakdown keeps one row per night', function () {
    $rows = group([room('2026-10-12'), room('2026-10-13')], ['nightly_breakdown' => true])->groups[0]->rows;

    expect($rows)->toHaveCount(2);
});

test('nights of two units never merge', function () {
    $groups = group([room('2026-10-12', unit: 1), room('2026-10-13', unit: 2)], ['show_unit_on_lines' => false]);

    expect($groups->groups[0]->rows)->toHaveCount(2);
});

test('taxes are summed per tax or as one total', function () {
    $rows = [
        room('2026-10-12'),
        documentRow(TransactionKind::Tax, 'Service tax 8%', '2026-10-12', '20.00'),
        documentRow(TransactionKind::Tax, 'Tourism tax', '2026-10-12', '10.00'),
        documentRow(TransactionKind::Tax, 'Service tax 8%', '2026-10-13', '20.00'),
    ];

    $perTax = group($rows);
    $single = group($rows, ['tax_breakdown' => false]);

    expect(collect($perTax->taxes)->map(fn ($tax) => [$tax->label, $tax->amount])->all())->toBe([['Service tax 8%', '40.00'], ['Tourism tax', '10.00']])
        ->and(collect($single->taxes)->map(fn ($tax) => [$tax->label, $tax->amount])->all())->toBe([['Tax', '50.00']])
        ->and($perTax->chargesSubtotal)->toBe('250.00')
        ->and($perTax->total)->toBe('300.00')
        ->and($single->total)->toBe('300.00');
});

test('a discount merges like a room and lowers the total', function () {
    $groups = group([
        room('2026-10-12'), room('2026-10-13'),
        documentRow(TransactionKind::Adjustment, 'Early bird', '2026-10-12', '-25.00', 1, nightly: true),
        documentRow(TransactionKind::Adjustment, 'Early bird', '2026-10-13', '-25.00', 1, nightly: true),
    ]);

    expect(collect($groups->groups[0]->rows)->map->text()->all())->toBe(['Room, 2 nights × 250.00', 'Early bird, 2 nights × -25.00'])
        ->and($groups->chargesSubtotal)->toBe('450.00');
});

test('only nightly rows merge', function () {
    $laundry = fn (string $date) => documentRow(TransactionKind::Charge, 'Laundry', $date, '15.00', 1);
    $breakfast = fn (string $date) => documentRow(TransactionKind::Charge, 'Breakfast', $date, '20.00', 1, nightly: true);

    $rows = group([$laundry('2026-10-12'), $laundry('2026-10-13'), $breakfast('2026-10-12'), $breakfast('2026-10-13')])->groups[0]->rows;

    expect(collect($rows)->map->text()->all())->toBe(['Laundry', 'Laundry', 'Breakfast, 2 nights × 20.00']);
});

function roomRow(string $date, string $room, string $amount = '250.00', int $unit = 1, string $description = 'Room', bool $nightly = true): DocumentRow
{
    return new DocumentRow(TransactionKind::Charge, $description, CarbonImmutable::parse($date), 1, $amount, $amount, $unit, "Room {$room}", nightly: $nightly, room: $room);
}

test('the room column shows for two units and not for one or when grouping is on', function () {
    $two = [roomRow('2026-10-12', '103'), roomRow('2026-10-12', '104', unit: 2)];
    $one = [roomRow('2026-10-12', '103'), roomRow('2026-10-13', '103')];

    expect(group($two, ['show_unit_on_lines' => false])->showRoomColumn)->toBeTrue()
        ->and(group($one, ['show_unit_on_lines' => false])->showRoomColumn)->toBeFalse()
        ->and(group($two)->showRoomColumn)->toBeFalse();
});

test('ungrouped lines sort by date, then room, then posting order', function () {
    $groups = group([
        roomRow('2026-10-13', '104', unit: 2, description: 'Trip A', nightly: false),
        roomRow('2026-10-13', '103', description: 'Trip B', nightly: false),
        roomRow('2026-10-12', '104', unit: 2, description: 'Trip C', nightly: false),
        roomRow('2026-10-13', '103', description: 'Trip D', nightly: false),
    ], ['show_unit_on_lines' => false]);

    expect(collect($groups->groups[0]->rows)->map->description->all())->toBe(['Trip C', 'Trip B', 'Trip D', 'Trip A']);
});

test('merged rows keep their room and an unassigned unit shows the room type code', function () {
    $groups = group([
        roomRow('2026-10-12', '103'), roomRow('2026-10-13', '103'),
        roomRow('2026-10-12', 'DLX', '230.00', 2), roomRow('2026-10-13', 'DLX', '230.00', 2),
    ], ['show_unit_on_lines' => false]);
    $rows = $groups->groups[0]->rows;

    expect(collect($rows)->map(fn ($row) => [$row->room, $row->text()])->all())->toBe([
        ['103', 'Room, 2 nights × 250.00'],
        ['DLX', 'Room, 2 nights × 230.00'],
    ]);
});

function taxRow(string $description, string $amount, ?string $number): DocumentRow
{
    return new DocumentRow(TransactionKind::Tax, $description, CarbonImmutable::parse('2026-10-12'), 1, $amount, $amount, taxNumber: $number);
}

test('a tax line carries the distinct registration numbers of its taxes', function () {
    $groups = group([
        room('2026-10-12'),
        taxRow('Service tax 8%', '20.00', 'SST W10-1'),
        taxRow('Service tax 8%', '4.00', 'SST W10-1'),
        taxRow('Tourism tax', '10.00', null),
    ]);

    expect(collect($groups->taxes)->mapWithKeys(fn ($tax) => [$tax->label => $tax->numbers])->all())
        ->toBe(['Service tax 8%' => ['SST W10-1'], 'Tourism tax' => []]);
});

test('with the tax breakdown off the one Tax line holds every distinct number', function () {
    $groups = group([
        taxRow('Service tax 8%', '20.00', 'SST W10-1'),
        taxRow('Tourism tax', '10.00', 'TTX 77'),
        taxRow('Service tax 8%', '4.00', 'SST W10-1'),
    ], ['tax_breakdown' => false]);

    expect($groups->taxes)->toHaveCount(1)
        ->and($groups->taxes[0]->amount)->toBe('34.00')
        ->and($groups->taxes[0]->numbers)->toBe(['SST W10-1', 'TTX 77']);
});

test('the Summary level prints one row per unit before tax and one Other charges row', function () {
    $discount = documentRow(TransactionKind::Adjustment, 'Promo', '2026-10-13', '-50.00', 1);
    $groups = app(DocumentLines::class)->group([
        new DocumentRow(TransactionKind::Charge, 'Room', CarbonImmutable::parse('2026-10-12'), 1, '250.00', '250.00', 1, 'Unit 1', nightly: true, unitSummary: 'Room 103 · Deluxe King'),
        new DocumentRow(TransactionKind::Charge, 'Room', CarbonImmutable::parse('2026-10-13'), 1, '250.00', '250.00', 1, 'Unit 1', nightly: true, unitSummary: 'Room 103 · Deluxe King'),
        new DocumentRow(TransactionKind::Charge, 'Breakfast', CarbonImmutable::parse('2026-10-13'), 1, '30.00', '30.00', 1, 'Unit 1', nightly: true, unitSummary: 'Room 103 · Deluxe King'),
        new DocumentRow(TransactionKind::Charge, 'Island trip', CarbonImmutable::parse('2026-10-14'), 1, '360.00', '360.00', 1, 'Unit 1', unitSummary: 'Room 103 · Deluxe King'),
        $discount,
        room('2026-10-12', '200.00', unit: 2),
        documentRow(TransactionKind::Charge, 'Airport transfer', '2026-10-12', '120.00'),
        documentRow(TransactionKind::Tax, 'Service tax 8%', '2026-10-12', '96.00'),
    ], new DocumentLineOptions(unitOnLines: false, nightlyBreakdown: true, oneRowPerUnit: true));
    $rows = $groups->groups[0]->rows;

    expect($groups->groups)->toHaveCount(1)
        ->and($groups->groups[0]->heading)->toBeNull()
        ->and($groups->showRoomColumn)->toBeFalse()
        ->and(collect($rows)->map->text()->all())->toBe(['Room 103 · Deluxe King, 2 nights', 'Unit 2, 1 night', 'Other charges'])
        ->and(collect($rows)->map->amount->all())->toBe(['840.00', '200.00', '120.00'])
        ->and($rows[0]->dateFrom->toDateString())->toBe('2026-10-12')
        ->and($rows[0]->dateTo->toDateString())->toBe('2026-10-14')
        ->and($groups->taxes)->toHaveCount(1)
        ->and($groups->total)->toBe('1256.00');
});

/** A charge, discount or tax row of a proforma with tax columns. */
function taxedRow(TransactionKind $kind, string $key, string $amount, ?string $parent = null, ?DocumentRowTax $tax = null, string $date = '2026-10-12', int $quantity = 1, array $applying = [], ?int $guests = null): DocumentRow
{
    $description = $kind === TransactionKind::Tax ? 'Tax '.$tax?->code : 'Room';

    return new DocumentRow($kind, $description, CarbonImmutable::parse($date), $quantity, $amount, $amount, 1, 'Room 103', nightly: true, source: new DocumentRowSource($key, $parent), tax: $tax, applyingTaxes: $applying, packageGuests: $guests);
}

function groupWithTaxColumns(array $rows, bool $taxBreakdown = true, bool $oneRowPerUnit = false): DocumentLineGroups
{
    return app(DocumentLines::class)->group($rows, new DocumentLineOptions(oneRowPerUnit: $oneRowPerUnit, taxBreakdown: $taxBreakdown, amountColumns: true, taxColumns: true));
}

/** @return list<array{0: int|null, 1: string|null, 2: string, 3: string|null, 4: string, 5: string}> */
function taxCells(DocumentLineGroups $groups): array
{
    return array_map(fn ($row): array => [$row->tax->quantity, $row->tax->unitPrice(), $row->tax->net, $row->tax->rate, $row->tax->amount, $row->tax->total()], $groups->groups[0]->rows);
}

test('tax columns name one percentage tax by its code and keep a flat tax to the totals', function () {
    $groups = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '3510.19', quantity: 2),
        taxedRow(TransactionKind::Tax, 'a1', '280.82', 'a', new DocumentRowTax(1, 'VAT', '8.00')),
        taxedRow(TransactionKind::Tax, 'a2', '10.00', 'a', new DocumentRowTax(2, 'CITY', null)),
    ]);

    expect(taxCells($groups))->toBe([[2, '1755.10', '3510.19', '8%', '280.82', '3791.01']])
        ->and($groups->amountColumns->totalExcluding())->toBe('Total excl. VAT')
        ->and($groups->amountColumns->tax())->toBe('VAT')
        ->and($groups->amountColumns->totalIncluding())->toBe('Total incl. VAT')
        ->and($groups->total)->toBe('3801.01');
});

test('two percentage taxes share the columns under the plain word tax', function () {
    $groups = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '100.00'),
        taxedRow(TransactionKind::Tax, 'a2', '8.00', 'a', new DocumentRowTax(2, 'SST', '8.00')),
        taxedRow(TransactionKind::Tax, 'a1', '7.50', 'a', new DocumentRowTax(1, 'SVC', '7.50')),
    ]);

    expect(taxCells($groups))->toBe([[1, '100.00', '100.00', '7.5% + 8%', '15.50', '115.50']])
        ->and($groups->amountColumns->tax())->toBe('Tax')
        ->and($groups->amountColumns->totalIncluding())->toBe('Total incl. tax');
});

test('without a percentage tax the tax columns are left out', function () {
    $groups = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '100.00'),
        taxedRow(TransactionKind::Tax, 'a1', '10.00', 'a', new DocumentRowTax(1, 'TTX', null)),
    ]);

    expect($groups->amountColumns->hasTax)->toBeFalse()
        ->and($groups->amountColumns->totalExcluding())->toBe('Total')
        ->and(taxCells($groups))->toBe([[1, '100.00', '100.00', null, '0.00', '100.00']]);
});

test('a discount row takes its share of the tax, held on the charge or on the discount', function (array $taxes) {
    $groups = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '250.00'),
        taxedRow(TransactionKind::Adjustment, 'd', '-25.00', 'a'),
        ...array_map(fn (array $tax): DocumentRow => taxedRow(TransactionKind::Tax, $tax[0], $tax[1], $tax[2], new DocumentRowTax(1, 'SST', '8.00')), $taxes),
    ]);

    expect(array_map(fn (array $row): array => array_slice($row, 2), taxCells($groups)))->toBe([['250.00', '8%', '20.00', '270.00'], ['-25.00', '8%', '-2.00', '-27.00']]);
})->with([
    'on the charge' => [[['t', '18.00', 'a']]],
    'on the discount' => [[['t', '20.00', 'a'], ['u', '-2.00', 'd']]],
]);

test('a rate that no longer explains the tax is left blank and the amounts still add up', function () {
    $groups = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '200.00'),
        taxedRow(TransactionKind::Adjustment, 'd', '-50.00', 'a'),
        taxedRow(TransactionKind::Tax, 't', '9.00', 'a', new DocumentRowTax(1, 'SST', '8.00')),
    ]);

    expect(array_map(fn (array $row): array => array_slice($row, 2), taxCells($groups)))->toBe([['200.00', null, '12.00', '212.00'], ['-50.00', null, '-3.00', '-53.00']]);
});

test('merged nights add up their quantity, and package nights keep the guests as the quantity', function () {
    $sst = new DocumentRowTax(1, 'SST', '8.00');
    $nights = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '100.00'), taxedRow(TransactionKind::Tax, 'a1', '8.00', 'a', $sst),
        taxedRow(TransactionKind::Charge, 'b', '100.00', date: '2026-10-13'), taxedRow(TransactionKind::Tax, 'b1', '8.00', 'b', $sst),
    ]);
    $package = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '1000.00', guests: 2), taxedRow(TransactionKind::Tax, 'a1', '80.00', 'a', $sst),
        taxedRow(TransactionKind::Charge, 'b', '2510.00', date: '2026-10-13', guests: 2), taxedRow(TransactionKind::Tax, 'b1', '200.80', 'b', $sst),
    ]);

    expect(taxCells($nights))->toBe([[2, '100.00', '200.00', '8%', '16.00', '216.00']])
        ->and(taxCells($package))->toBe([[2, '1755.00', '3510.00', '8%', '280.80', '3790.80']]);
});

test('a tax that applies but is not charged prints as 0.00, only with the tax breakdown', function () {
    $rows = [
        taxedRow(TransactionKind::Charge, 'a', '100.00', applying: [1 => 'Service tax', 2 => 'Tourism tax']),
        taxedRow(TransactionKind::Tax, 'a1', '8.00', 'a', new DocumentRowTax(1, 'SST', '8.00')),
    ];
    $lines = fn (DocumentLineGroups $groups): array => array_map(fn ($tax): array => [$tax->label, $tax->amount], $groups->taxes);

    expect($lines(groupWithTaxColumns($rows)))->toBe([['Tax SST', '8.00'], ['Tourism tax', '0.00']])
        ->and($lines(groupWithTaxColumns($rows, taxBreakdown: false)))->toBe([['Tax', '8.00']]);
});

test('the Summary level sums the tax of a room and prints no quantity or unit price', function () {
    $sst = new DocumentRowTax(1, 'SST', '8.00');
    $groups = groupWithTaxColumns([
        taxedRow(TransactionKind::Charge, 'a', '100.00'), taxedRow(TransactionKind::Tax, 'a1', '8.00', 'a', $sst),
        taxedRow(TransactionKind::Charge, 'b', '50.00'), taxedRow(TransactionKind::Tax, 'b1', '4.00', 'b', $sst),
    ], oneRowPerUnit: true);

    expect(taxCells($groups))->toBe([[null, null, '150.00', '8%', '12.00', '162.00']]);
});

test('a rounding is in the total only, and a removed one is nowhere', function () {
    $rounding = fn (string $amount, int $lineId): DocumentRow => new DocumentRow(TransactionKind::Adjustment, 'Rounding', CarbonImmutable::parse('2026-10-12'), 1, $amount, $amount, lineId: $lineId, rounding: true);
    $kept = group([room('2026-10-12', lineId: 1), $rounding('-0.01', 2)]);
    $removed = group([room('2026-10-12', lineId: 1), $rounding('-0.01', 2), documentRow(TransactionKind::Adjustment, 'Rounding', '2026-10-12', '0.01', lineId: 3, reversalOfId: 2)]);

    expect([$kept->rounding, $kept->chargesSubtotal, $kept->total])->toBe(['-0.01', '250.00', '249.99'])
        ->and($kept->groups)->toHaveCount(1)
        ->and([$removed->rounding, $removed->total])->toBe([null, '250.00'])
        ->and($removed->groups)->toHaveCount(1);
});
