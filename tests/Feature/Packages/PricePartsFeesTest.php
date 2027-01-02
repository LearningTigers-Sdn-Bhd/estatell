<?php

use App\Actions\FrontDesk\CancelUnit;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\FolioLine;
use App\Models\RoomRevenuePolicy;
use App\Models\TransactionCode;
use App\Services\Folio\PolicyFeeQuotes;
use App\Services\Reservations\UnitActionPreview;
use Brick\Money\Money;

require_once __DIR__.'/../Support/PricePartsSetup.php';

/** A booked package whose cancellation costs `$percent` of the stay, with SST on the fee's code. */
function feePartsSetup(bool $split, string $percent = '100.00', SystemTransactionCode $code = SystemTransactionCode::CancellationRevenue): array
{
    $setup = pricePartsSetup();
    $setup['plan']->update(['split_policy_fees' => $split]);
    $feeCode = TransactionCode::factory()->system($code)->create(['property_id' => $setup['property']->id]);
    $setup['sst']->applicableTransactionCodes()->attach($feeCode);
    RoomRevenuePolicy::factory()->for($setup['property'])->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::WholeStay)->percentage($percent)->create();

    return [...$setup, 'feeCode' => $feeCode, 'unit' => bookPriceParts($setup)];
}

test('a cancellation fee is taxed whole, or split like the package, and the preview shows what is charged', function (bool $split, string $percent, array $lines, string $total) {
    $setup = feePartsSetup($split, $percent);
    $preview = app(UnitActionPreview::class)->fee($setup['unit'], SystemTransactionCode::CancellationRevenue);
    $quote = app(PolicyFeeQuotes::class)->for($setup['unit'], $setup['feeCode'], Money::of($preview->fee, 'MYR'));

    expect(app(CancelUnit::class)($setup['owner'], $setup['unit'])->refusal)->toBeNull();

    $posted = FolioLine::query()->orderBy('id')->get();

    expect($posted->pluck('amount', 'description')->all())->toEqual($lines)
        ->and(number_format($posted->sum('amount'), 2, '.', ''))->toBe($total)
        ->and((string) $quote->grossAmount->getAmount())->toBe($total);
})->with([
    'whole' => [false, '100.00', ['Cancellation fee' => '3706.04', 'SST' => '296.48'], '4002.52'],
    'split' => [true, '100.00', ['Cancellation fee' => '1062.00', 'SST' => '84.96', 'Cancellation fee · Other tours' => '2644.04'], '3791.00'],
    'split, half the stay' => [true, '50.00', ['Cancellation fee' => '531.00', 'SST' => '42.48', 'Cancellation fee · Other tours' => '1322.02'], '1895.50'],
]);

test('a late check-out fee never splits', function () {
    $setup = feePartsSetup(true, code: SystemTransactionCode::LateCheckoutRevenue);
    $quote = app(PolicyFeeQuotes::class)->for($setup['unit'], $setup['feeCode'], Money::of('100.00', 'MYR'));

    expect($quote->parts)->toBe([])->and((string) $quote->grossAmount->getAmount())->toBe('108.00');
});
