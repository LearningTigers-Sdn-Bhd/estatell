<?php

use App\Actions\Folio\PostAdjustment;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\PostRounding;
use App\Actions\Folio\RemoveRounding;
use App\Enums\FolioStatus;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Features\AccountingIntegration;
use App\Models\AccountingConnection;
use App\Models\BusinessDate;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;
use App\Models\User;
use App\Services\Folio\FolioBalance;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

/**
 * A live property with an open business date and the Rounding and Adjustment codes, and an open folio of a CheckedIn
 * unit that owes 0.01.
 *
 * @return array{property: Property, staff: User, unit: ReservationUnit, folio: Folio}
 */
function roundingSetup(): array
{
    $property = Property::factory()->live()->create();
    PropertySetting::factory()->for($property)->create();
    BusinessDate::factory()->create(['property_id' => $property->id]);

    foreach ([SystemTransactionCode::Rounding, SystemTransactionCode::Adjustment] as $code) {
        TransactionCode::factory()->system($code)->create(['property_id' => $property->id]);
    }

    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $unit = ReservationUnit::factory()->checkedIn()->create(['reservation_id' => $reservation->id]);
    $folio = Folio::factory()->forUnit($unit)->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    $staff = User::factory()->create(['property_id' => $property->id]);
    app(PostAdjustment::class)($staff, $folio, '0.01', 'Left over', 'test:left-over');

    return ['property' => $property, 'staff' => $staff, 'unit' => $unit, 'folio' => $folio];
}

function roundFolio(array $setup, string $amount): PostingResult
{
    return app(PostRounding::class)($setup['staff'], $setup['folio'], $amount);
}

function roundingEvents(string $event): int
{
    return Activity::query()->where('event', $event)->count();
}

test('a rounding clears the last sen without a payment, a discount or a tax', function () {
    $setup = roundingSetup();
    $result = roundFolio($setup, '-0.01');
    $line = $result->line();

    expect($result->isRefused())->toBeFalse()
        ->and($result->lines)->toHaveCount(1)
        ->and($line->amount)->toBe('-0.01')
        ->and($line->kind)->toBe(TransactionKind::Adjustment)
        ->and($line->transactionCode->system_key)->toBe('rounding')
        ->and($line->parent_line_id)->toBeNull()
        ->and($line->posting_date->toDateString())->toBe(BusinessDate::query()->where('property_id', $setup['property']->id)->sole()->date->toDateString())
        ->and($line->payment()->exists())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($setup['folio']))->toBe('0.00')
        ->and(roundingEvents('folio.rounding_posted'))->toBe(1);
});

test('a folio with no charges yet can take a rounding', function () {
    $setup = roundingSetup();
    $setup['folio'] = Folio::factory()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['folio']->reservation_id]);

    expect(roundFolio($setup, '-0.01')->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($setup['folio']))->toBe('-0.01');
});

test('a rounding is at most 0.05 either way', function (string $amount, ?string $posted) {
    $setup = roundingSetup();
    $result = roundFolio($setup, $amount);

    expect($result->line()?->amount)->toBe($posted)
        ->and($result->refusal)->toBe($posted === null ? PostingResult::REFUSAL_ROUNDING_AMOUNT_INVALID : null)
        ->and(roundingEvents('folio.rounding_posted'))->toBe($posted === null ? 0 : 1);
})->with([
    'most added' => ['0.05', '0.05'],
    'most taken off' => ['-0.05', '-0.05'],
    'above the limit' => ['0.06', null],
    'below the limit' => ['-0.06', null],
    'three decimals' => ['0.005', null],
    'zero' => ['-0.00', null],
    'not a number' => ['abc', null],
]);

test('a second rounding is refused until the first is removed', function () {
    $setup = roundingSetup();
    $first = roundFolio($setup, '-0.01');

    expect(roundFolio($setup, '-0.01')->refusal)->toBe(PostingResult::REFUSAL_ROUNDING_EXISTS)
        ->and(roundingEvents('folio.rounding_posted'))->toBe(1);

    $removed = app(RemoveRounding::class)($setup['staff'], $first->line());

    expect($removed->line()->amount)->toBe('0.01')
        ->and($removed->line()->reversal_of_id)->toBe($first->line()->id)
        ->and(app(FolioBalance::class)->forFolio($setup['folio']))->toBe('0.01')
        ->and(roundingEvents('folio.rounding_removed'))->toBe(1)
        ->and(roundFolio($setup, '-0.01')->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($setup['folio']))->toBe('0.00');
});

test('only a rounding that was not removed can be removed', function () {
    $setup = roundingSetup();
    $remove = fn (FolioLine $line): PostingResult => app(RemoveRounding::class)($setup['staff'], $line);
    $rounding = roundFolio($setup, '-0.01')->line();
    $reversal = $remove($rounding)->line();

    expect($remove($rounding)->refusal)->toBe(PostingResult::REFUSAL_ALREADY_REVERSED)
        ->and($remove($reversal)->refusal)->toBe(PostingResult::REFUSAL_NOT_A_ROUNDING)
        ->and($remove($setup['folio']->lines()->where('idempotency_key', 'test:left-over')->sole())->refusal)->toBe(PostingResult::REFUSAL_NOT_A_ROUNDING)
        ->and(roundingEvents('folio.rounding_removed'))->toBe(1);
});

test('a closed folio takes no rounding and keeps the one it has', function () {
    $setup = roundingSetup();
    $line = roundFolio($setup, '-0.01')->line();
    $setup['folio']->forceFill(['status' => FolioStatus::Closed])->save();

    expect(roundFolio($setup, '-0.01')->refusal)->toBe(PostingResult::REFUSAL_FOLIO_NOT_OPEN)
        ->and(app(RemoveRounding::class)($setup['staff'], $line)->refusal)->toBe(PostingResult::REFUSAL_FOLIO_NOT_OPEN)
        ->and($setup['folio']->lines()->count())->toBe(2);
});

test('a rounding that settles the folio of a checked-out unit closes it', function () {
    $setup = roundingSetup();
    $setup['unit']->forceFill(['status' => 'checked_out', 'checked_out_at' => now()])->save();
    roundFolio($setup, '-0.01');

    expect($setup['folio']->refresh()->status)->toBe(FolioStatus::Closed);
});

test('a hotel that sends journals maps the Rounding code first', function (bool $enabled, bool $feature, ?string $account, ?string $refusal) {
    $setup = roundingSetup();
    AccountingConnection::factory()->for($setup['property'])->create(['enabled' => $enabled]);
    TransactionCode::query()->where('property_id', $setup['property']->id)->where('system_key', 'rounding')->update(['gl_account_code' => $account]);

    if ($feature) {
        Feature::for($setup['property'])->activate(AccountingIntegration::class);
    } else {
        Feature::for($setup['property'])->deactivate(AccountingIntegration::class);
    }

    expect(roundFolio($setup, '-0.01')->refusal)->toBe($refusal);
})->with([
    'not mapped' => [true, true, null, PostingResult::REFUSAL_ROUNDING_NOT_MAPPED],
    'mapped' => [true, true, '900-000', null],
    'connection off' => [false, true, null, null],
    'feature off' => [true, false, null, null],
]);

test('a rounding of an earlier day is removed only when its code has an account', function (int $days, ?string $account, ?string $refusal) {
    $setup = roundingSetup();
    $line = roundFolio($setup, '-0.01')->line();
    BusinessDate::query()->where('property_id', $setup['property']->id)->sole()->update(['date' => $line->posting_date->addDays($days)]);
    AccountingConnection::factory()->for($setup['property'])->create(['enabled' => true]);
    Feature::for($setup['property'])->activate(AccountingIntegration::class);
    TransactionCode::query()->where('property_id', $setup['property']->id)->where('system_key', 'rounding')->update(['gl_account_code' => $account]);

    expect(app(RemoveRounding::class)($setup['staff'], $line)->refusal)->toBe($refusal)
        ->and($line->reversal()->exists())->toBe($refusal === null)
        ->and(roundingEvents('folio.rounding_removed'))->toBe($refusal === null ? 1 : 0);
})->with([
    'next day, not mapped' => [1, null, PostingResult::REFUSAL_ROUNDING_NOT_MAPPED],
    'next day, mapped' => [1, '900-000', null],
    'same day, not mapped' => [0, null, null],
]);
