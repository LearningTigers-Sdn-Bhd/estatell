<?php

use App\Actions\Packages\ReopenTripInvoice;
use App\Actions\Packages\SettleTripResult;
use App\Actions\Packages\SettleTripToCityLedger;
use App\Actions\Packages\TripInvoiceResult;
use App\Enums\FolioStatus;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Models\ArInvoice;
use App\Models\Company;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;
use App\Models\Trip;
use App\Services\CityLedger\ArInvoicePrinter;
use App\Services\Packages\TripInvoicing;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TripSetup.php';

/**
 * A checked-out agent trip: Sepilok (the trip lodge) with its Master folio paid by the agent and 300.00 of charges,
 * then Kinabatangan with its Master folio owing 500.00.
 *
 * @return array{0: array<string, mixed>, 1: Folio, 2: Folio, 3: Company}
 */
function stSetup(): array
{
    $setup = tripSetup();
    $result = bookTrip($setup, tripData($setup));
    $agent = Company::factory()->create(['property_id' => $setup['sepilok']->id, 'name' => 'Borneo Trails']);

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        foreach ([SystemTransactionCode::TripSettlement, SystemTransactionCode::DirectBillPayment] as $code) {
            TransactionCode::factory()->system($code)->create(['property_id' => $setup[$lodge]->id]);
        }
    }

    ReservationUnit::query()->update(['status' => UnitStatus::CheckedOut, 'checked_in_at' => now(), 'checked_out_at' => now()]);
    $lead = Folio::factory()->master()->create(['property_id' => $setup['sepilok']->id, 'reservation_id' => $result->lead->id, 'payer_company_id' => $agent->id]);
    $other = Folio::factory()->master()->create(['property_id' => $setup['kinabatangan']->id, 'reservation_id' => $result->stays[0]->id]);
    FolioLine::factory()->create(['folio_id' => $lead->id, 'unit_amount' => '300.00', 'amount' => '300.00']);
    FolioLine::factory()->create(['folio_id' => $other->id, 'unit_amount' => '500.00', 'amount' => '500.00']);

    return [$setup, $lead, $other, $agent];
}

function stSettle(array $setup, Folio $folio): SettleTripResult
{
    return app(SettleTripToCityLedger::class)($setup['manager'], $setup['sepilok'], $folio->reservation);
}

test('settling an agent trip moves each lodge balance to the lead and bills the trip total on one AR invoice', function () {
    [$setup, $lead, $other, $agent] = stSetup();

    $result = stSettle($setup, $other);
    $trip = Trip::query()->sole();
    $invoice = ArInvoice::query()->sole();
    $settlement = fn (Folio $folio) => FolioLine::query()->where('folio_id', $folio->id)
        ->whereHas('transactionCode', fn ($codes) => $codes->where('system_key', SystemTransactionCode::TripSettlement->value))->sole();

    expect($result->isRefused())->toBeFalse()
        ->and((string) $invoice->amount)->toBe('800.00')
        ->and($invoice->company_id)->toBe($agent->id)
        ->and($invoice->property_id)->toBe($setup['sepilok']->id)
        ->and($invoice->number)->toBe($trip->invoice_number)
        ->and($trip->ar_invoice_id)->toBe($invoice->id)
        ->and($trip->invoiced_at)->not->toBeNull()
        ->and((string) $settlement($other)->amount)->toBe('-500.00')
        ->and((string) $settlement($lead)->amount)->toBe('500.00')
        ->and($settlement($lead)->transfer_group_id)->toBe($settlement($other)->transfer_group_id)
        ->and($other->fresh()->status)->toBe(FolioStatus::Closed)
        ->and($other->fresh()->invoice_number)->toBeNull()
        ->and($lead->fresh()->status)->toBe(FolioStatus::Closed)
        ->and(Activity::query()->where('event', 'trip.settled')->exists())->toBeTrue();
});

test('the agent AR invoice prints each lodge folio and the trip cannot be settled or reopened again', function () {
    [$setup, , $other] = stSetup();
    stSettle($setup, $other);
    $document = app(ArInvoicePrinter::class)->forInvoice(ArInvoice::query()->sole());

    expect($document->tripParts)->toHaveCount(2)
        ->and($document->payments)->toBe([])
        ->and($document->amountDue)->toBe('800.00')
        ->and(stSettle($setup, $other)->refusal)->toBe(SettleTripResult::REFUSAL_ALREADY_SETTLED)
        ->and(app(ReopenTripInvoice::class)($setup['manager'], $setup['sepilok'], $other->reservation)->refusal)->toBe(TripInvoiceResult::REFUSAL_HAS_AR_INVOICE);

    $this->actingAs($setup['manager'])
        ->get(route('finance.city-ledger.invoices.pdf', ['property' => $setup['sepilok']->code, 'invoice' => ArInvoice::query()->sole()->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('settling is refused, writing nothing, when another folio of the trip still has a balance', function () {
    [$setup, , $other] = stSetup();
    $extras = Folio::factory()->thirdParty()->create(['property_id' => $setup['kinabatangan']->id, 'reservation_id' => $other->reservation_id]);
    FolioLine::factory()->create(['folio_id' => $extras->id]);

    $result = stSettle($setup, $other);

    expect($result->refusal)->toBe(SettleTripResult::REFUSAL_FOLIOS_OPEN)
        ->and($result->folios)->toBe(['Tanini Kinabatangan · '.$extras->number])
        ->and(ArInvoice::query()->count())->toBe(0)
        ->and(FolioLine::query()->count())->toBe(3);
});

test('settling rolls back every line when a stay is still in-house', function () {
    [$setup, $lead, $other] = stSetup();
    ReservationUnit::query()->where('reservation_id', $other->reservation_id)->update(['status' => UnitStatus::CheckedIn, 'checked_out_at' => null]);

    $result = stSettle($setup, $lead);

    expect($result->refusal)->toBe('units_in_house')
        ->and($result->folioName)->toBe('Tanini Kinabatangan · '.$other->number)
        ->and(FolioLine::query()->count())->toBe(2)
        ->and(Trip::query()->sole()->invoice_number)->toBeNull();
});

test('a trip whose lead is not billed to a company has no settle', function () {
    [$setup, $lead, $other] = stSetup();
    $lead->forceFill(['payer_company_id' => null])->save();

    expect(stSettle($setup, $other)->refusal)->toBe(SettleTripResult::REFUSAL_NO_COMPANY_FOLIO)
        ->and(app(TripInvoicing::class)->folios(Trip::query()->sole())->where('status', FolioStatus::Open))->toHaveCount(2);
});

test('the Trip card offers Settle trip to City ledger and the route bills the agent', function () {
    [$setup, $lead] = stSetup();

    $this->actingAs($setup['manager'])
        ->get(route('reservations.show', ['property' => $setup['sepilok']->code, 'reservation' => $lead->reservation_id]))
        ->assertInertia(fn ($page) => $page->where('tripMoney.billsAgent', true)->where('canSettleTrip', true));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.trip.settle', ['property' => $setup['sepilok']->code, 'reservation' => $lead->reservation_id]))
        ->assertSessionHasNoErrors();

    expect(ArInvoice::query()->count())->toBe(1);
});
