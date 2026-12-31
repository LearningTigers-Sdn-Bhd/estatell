<?php

use App\Actions\CityLedger\RecordArPayment;
use App\Actions\Packages\SettleTripResult;
use App\Actions\Packages\SettleTripToCityLedger;
use App\Data\CityLedger\NewArPaymentData;
use App\Enums\PaymentMethodType;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Models\ArInvoice;
use App\Models\ArPayment;
use App\Models\Company;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PaymentMethod;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;

require_once __DIR__.'/TripSetup.php';

/**
 * A checked-out agent trip: Sepilok (the trip lodge) with its Master folio paid by the agent, then
 * Kinabatangan with its own Master folio. By default they owe 300.00 and 500.00; 0.00 posts no line.
 *
 * @return array{0: array<string, mixed>, 1: Folio, 2: Folio, 3: Company}
 */
function stSetup(string $leadOwes = '300.00', string $otherOwes = '500.00'): array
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

    foreach ([[$lead, $leadOwes], [$other, $otherOwes]] as [$folio, $owes]) {
        if ($owes !== '0.00') {
            FolioLine::factory()->create(['folio_id' => $folio->id, 'unit_amount' => $owes, 'amount' => $owes]);
        }
    }

    return [$setup, $lead, $other, $agent];
}

function stSettle(array $setup, Folio $folio): SettleTripResult
{
    return app(SettleTripToCityLedger::class)($setup['manager'], $setup['sepilok'], $folio->reservation);
}

/**
 * @param  array{0: array<string, mixed>, 1: Folio, 2: Folio, 3: Company}  $made  From `stSetup()`
 * @return array{setup: array<string, mixed>, agent: Company, invoice: ArInvoice, method: PaymentMethod}
 */
function shareSettle(array $made): array
{
    [$setup, $lead, , $agent] = $made;
    stSettle($setup, $lead);
    $invoice = ArInvoice::query()->sole();
    $method = PaymentMethod::factory()->create(['property_id' => $setup['sepilok']->id, 'type' => PaymentMethodType::BankTransfer, 'requires_reference' => false]);

    return compact('setup', 'agent', 'invoice', 'method');
}

/**
 * A settled agent trip on one AR invoice from Sepilok, by default 300.00 for Sepilok and 500.00 for Kinabatangan.
 *
 * @return array{setup: array<string, mixed>, agent: Company, invoice: ArInvoice, method: PaymentMethod}
 */
function shareSetup(string $sepilok = '300.00', string $kinabatangan = '500.00'): array
{
    return shareSettle(stSetup($sepilok, $kinabatangan));
}

/**
 * @param  array<string, mixed>  $trip
 */
function sharePay(array $trip, string $amount, bool $allocate = true): ArPayment
{
    return app(RecordArPayment::class)($trip['setup']['manager'], $trip['agent'], new NewArPaymentData(
        paymentMethodId: $trip['method']->id,
        amount: $amount,
        idempotencyKey: fake()->uuid(),
    ), $allocate)->payment;
}
