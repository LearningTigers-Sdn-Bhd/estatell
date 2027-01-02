<?php

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\TransferLines;
use App\Data\Reports\ReportFilters;
use App\Enums\ReportGroup;
use App\Models\Folio;
use App\Models\PrintSetting;
use App\Models\RatePlanPart;
use App\Services\EInvoice\LhdnTaxType;
use App\Services\EInvoice\ReportableLines;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentLineRow;
use App\Services\Folio\FolioInvoice;
use App\Services\Reports\BookingPerformanceReport;
use App\Services\Reservations\BookingSummary;

require_once __DIR__.'/../Support/PricePartsSetup.php';

/** The setup with a second untaxed part, 100.00 an adult out of the hotel's own part, and the print settings. */
function documentPartsSetup(bool $combine): array
{
    $setup = pricePartsSetup();
    $guide = RatePlanPart::factory()->for($setup['plan'])->create(['charge_item_id' => $setup['item']->id, 'name' => 'Guide', 'position' => 1]);
    $setup['price']->partAmounts()->create(['rate_plan_part_id' => $guide->id, 'amount' => '100.00']);
    $setup['property']->printSetting()->delete();
    PrintSetting::factory()->for($setup['property'])->create(['combine_price_parts' => $combine]);
    $setup['property']->refresh();

    return $setup;
}

/** @return array<string, string> The printed lines: amount by description. */
function printedLines(?DocumentLineGroups $lines): array
{
    return collect($lines?->groups)->flatMap->rows->mapWithKeys(fn (DocumentLineRow $row): array => [$row->description => $row->amount])->all();
}

test('the invoice prints each part, or combines the parts with the same taxes', function (bool $combine, array $lines) {
    $setup = documentPartsSetup($combine);
    $unit = bookPriceParts($setup);
    $scheduled = app(BookingSummary::class)->for($setup['property'], $unit->reservation->refresh());
    postPriceParts($setup, $unit);
    $folio = Folio::query()->where('reservation_id', $unit->reservation_id)->sole();
    $invoice = app(FolioInvoice::class)->for($folio);

    expect(printedLines($invoice->lines))->toEqual($lines)
        ->and($invoice->lines->taxes[0]->amount)->toBe('68.96')
        ->and($invoice->total)->toBe('3775.00')
        ->and(array_values(printedLines($scheduled->lines)))->toEqual(array_values($lines))
        ->and($scheduled->lines->total)->toBe('3775.00');
})->with([
    'each part' => [false, ['Room · Wildlife package' => '862.00', 'Other tours' => '2644.04', 'Guide' => '200.00']],
    'combined' => [true, ['Room · Wildlife package' => '862.00', 'Other tours, Guide' => '2844.04']],
]);

test('parts moved to another folio still combine', function () {
    $setup = documentPartsSetup(true);
    $unit = bookPriceParts($setup);
    postPriceParts($setup, $unit);
    $folio = Folio::query()->where('reservation_id', $unit->reservation_id)->sole();
    $target = app(CreateFolio::class)($unit->reservation, $unit);
    app(TransferLines::class)($setup['owner'], $folio->lines()->whereNull('parent_line_id')->get()->all(), $target);

    expect(printedLines(app(FolioInvoice::class)->for($target->refresh())->lines))->toEqual(['Room · Wildlife package' => '862.00', 'Other tours, Guide' => '2844.04']);
});

test('the e-invoice reports the tax on the own part only', function () {
    $setup = documentPartsSetup(false);
    $unit = bookPriceParts($setup);
    postPriceParts($setup, $unit);
    $split = app(ReportableLines::class)->split(Folio::query()->where('reservation_id', $unit->reservation_id)->sole(), new LhdnTaxType);

    expect((string) $split['net'])->toBe('3706.04')
        ->and((string) $split['tax'])->toBe('68.96')
        ->and((string) $split['untaxed'])->toBe('2844.04');
});

test('booking performance counts only the own part as room revenue', function () {
    $setup = documentPartsSetup(false);
    bookPriceParts($setup);
    $today = now()->toDateString();
    $rows = app(BookingPerformanceReport::class)->rows($setup['property'], new ReportFilters($today, $today, group: ReportGroup::RoomType));

    expect($rows)->toHaveCount(1)->and($rows[0]->revenue)->toBe('862.00');
});
