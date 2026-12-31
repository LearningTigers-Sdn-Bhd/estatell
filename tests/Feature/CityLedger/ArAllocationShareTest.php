<?php

use App\Actions\CityLedger\AcceptCompanyPaymentSlip;
use App\Actions\CityLedger\AllocateArPayment;
use App\Actions\CityLedger\IssueCreditNote;
use App\Actions\CityLedger\ReverseAllocation;
use App\Enums\ArInvoiceStatus;
use App\Enums\PaymentProofStatus;
use App\Models\ArAllocation;
use App\Models\ArAllocationShare;
use App\Models\ArInvoice;
use App\Models\ArPayment;
use App\Models\PaymentProof;
use App\Services\CityLedger\ArPaymentReceipt;
use App\Services\CityLedger\ArReceiptLine;
use App\Services\Property\PrintProfile;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AgentTripSetup.php';

/**
 * The shares of a payment's allocations as [Sepilok, Kinabatangan], null where a lodge has no share.
 *
 * @param  array<string, mixed>  $trip
 * @return array{0: string|null, 1: string|null}
 */
function sharesOf(array $trip, ArPayment $payment): array
{
    $shares = ArAllocationShare::query()->whereIn('ar_allocation_id', $payment->allocations()->select('id'))->pluck('amount', 'property_id');

    return [$shares[$trip['setup']['sepilok']->id] ?? null, $shares[$trip['setup']['kinabatangan']->id] ?? null];
}

test('a full payment of a trip invoice gives each lodge what it billed', function () {
    $trip = shareSetup();

    $payment = sharePay($trip, '800.00');

    expect(sharesOf($trip, $payment))->toBe(['300.00', '500.00'])
        ->and($trip['invoice']->fresh()->status)->toBe(ArInvoiceStatus::Settled)
        ->and(Activity::query()->where('event', 'ar_payment.allocated')->sole()->properties['allocations'][0]['shares'])->toBe([
            ['property_id' => $trip['setup']['sepilok']->id, 'amount' => '300.00'],
            ['property_id' => $trip['setup']['kinabatangan']->id, 'amount' => '500.00'],
        ]);
});

test('part payments with odd cents end at the exact part of each lodge', function () {
    $trip = shareSetup('100.00', '200.00');

    expect(sharesOf($trip, sharePay($trip, '100.00')))->toBe(['33.34', '66.66'])
        ->and(sharesOf($trip, sharePay($trip, '0.01')))->toBe(['0.01', null])
        ->and(sharesOf($trip, sharePay($trip, '199.99')))->toBe(['66.65', '133.34']);
});

test('only the trip invoice is split when one payment also covers a normal invoice and leaves credit', function () {
    $trip = shareSetup();
    $normal = ArInvoice::factory()->create(['property_id' => $trip['setup']['sepilok']->id, 'company_id' => $trip['agent']->id, 'amount' => '150.00']);

    $payment = sharePay($trip, '1000.00');

    expect(sharesOf($trip, $payment))->toBe(['300.00', '500.00'])
        ->and($payment->allocations()->count())->toBe(2)
        ->and($payment->allocations()->where('ar_invoice_id', $normal->id)->sole()->shares)->toHaveCount(0);
});

test('a lodge that owes nothing gets no share', function () {
    $trip = shareSetup('300.00', '0.00');

    sharePay($trip, '300.00');

    expect($trip['invoice']->fresh()->status)->toBe(ArInvoiceStatus::Settled)
        ->and(ArAllocationShare::query()->count())->toBe(0);
});

test('a trip lodge with no part of its own gives the whole payment to the other lodge', function () {
    $trip = shareSetup('0.00', '500.00');

    expect(sharesOf($trip, sharePay($trip, '123.45')))->toBe([null, '123.45']);
});

test('a trip lodge in credit lowers what the other lodge gets', function () {
    $trip = shareSetup('-100.00', '500.00');

    expect((string) $trip['invoice']->amount)->toBe('400.00')
        ->and(sharesOf($trip, sharePay($trip, '400.00')))->toBe([null, '400.00']);
});

test('a second stay at the trip lodge counts in the trip lodge part', function () {
    $made = stSetup();
    $made[2]->forceFill(['property_id' => $made[0]['sepilok']->id])->save();
    $trip = shareSettle($made);

    sharePay($trip, '800.00');

    expect($trip['invoice']->fresh()->status)->toBe(ArInvoiceStatus::Settled)
        ->and(ArAllocationShare::query()->count())->toBe(0);
});

test('a credit note lowers the part of each lodge in proportion', function () {
    $trip = shareSetup();
    app(IssueCreditNote::class)($trip['setup']['manager'], $trip['invoice'], '80.00', 'Discount agreed');

    expect(sharesOf($trip, sharePay($trip, '720.00')))->toBe(['270.00', '450.00']);
});

test('a reversed allocation no longer counts, so matching again splits as the first time', function () {
    $trip = shareSetup();
    $payment = sharePay($trip, '400.00');
    $manager = $trip['setup']['manager'];

    app(ReverseAllocation::class)($manager, $payment->allocations()->sole(), 'Wrong invoice');
    $again = app(AllocateArPayment::class)($manager, $payment, [$trip['invoice']->id => '400.00'])->allocations[0];

    expect($again->shares->pluck('amount')->all())->toBe(['150.00', '250.00'])
        ->and(sharesOf($trip, sharePay($trip, '400.00')))->toBe(['150.00', '250.00']);
});

test('money matched before shares were saved counts as the trip lodge part', function () {
    $trip = shareSetup();
    $old = sharePay($trip, '300.00', allocate: false);
    ArAllocation::factory()->create(['ar_payment_id' => $old->id, 'ar_invoice_id' => $trip['invoice']->id, 'amount' => '300.00']);

    expect(sharesOf($trip, sharePay($trip, '500.00')))->toBe([null, '500.00']);
});

test('an accepted payment slip of the agent is split too', function () {
    $trip = shareSetup();
    $slip = new PaymentProof;
    $slip->forceFill([
        'property_id' => $trip['setup']['sepilok']->id,
        'company_id' => $trip['agent']->id,
        'ar_invoice_id' => $trip['invoice']->id,
        'status' => PaymentProofStatus::Submitted,
        'amount' => '800.00',
        'reference' => 'MBB-1',
        'uploaded_by' => $trip['setup']['manager']->id,
    ])->save();

    $result = app(AcceptCompanyPaymentSlip::class)($trip['setup']['manager'], $slip, $trip['method']->id, '800.00');

    expect($result->isRefused())->toBeFalse()
        ->and(sharesOf($trip, $result->payment))->toBe(['300.00', '500.00']);
});

test('the receipt of a trip payment lists each invoice and property, then the credit, and adds up to the payment', function () {
    $trip = shareSetup();
    $sepilok = $trip['setup']['sepilok'];
    $normal = ArInvoice::factory()->create(['property_id' => $sepilok->id, 'company_id' => $trip['agent']->id, 'amount' => '150.00', 'due_on' => '2030-01-01']);
    $payment = sharePay($trip, '1000.00');

    $receipt = app(ArPaymentReceipt::class)->forPayment($payment);
    $html = view('pdf.ar-receipt', ['receipt' => $receipt, 'print' => app(PrintProfile::class)->for($sepilok)])->render();

    expect(array_map(fn (ArReceiptLine $line): array => [$line->invoiceNumber, $line->propertyName, $line->amount], $receipt->lines))->toBe([
        [$trip['invoice']->number, 'Tanini Sepilok', '300.00'],
        [$trip['invoice']->number, 'Tanini Kinabatangan', '500.00'],
        [$normal->number, 'Tanini Sepilok', '150.00'],
        [null, 'Tanini Sepilok', '50.00'],
    ])->and($html)->toContain('This payment covers', 'Tanini Kinabatangan', 'Credit on account');
});

test('the receipt of a payment with no trip invoice has no property lines', function () {
    $trip = shareSetup();
    $payment = sharePay($trip, '100.00', allocate: false);
    $normal = ArInvoice::factory()->create(['property_id' => $trip['setup']['sepilok']->id, 'company_id' => $trip['agent']->id, 'amount' => '100.00']);
    app(AllocateArPayment::class)($trip['setup']['manager'], $payment, [$normal->id => '100.00']);

    expect(app(ArPaymentReceipt::class)->forPayment($payment)->lines)->toBe([]);
});

test('the invoice page shows the part of each property under the payment', function () {
    $trip = shareSetup();
    sharePay($trip, '800.00');

    $this->actingAs($trip['setup']['manager'])
        ->get(route('finance.city-ledger.invoices.show', ['property' => $trip['setup']['sepilok']->code, 'invoice' => $trip['invoice']->id]))
        ->assertInertia(fn ($page) => $page
            ->where('invoice.allocations.0.shares.0.propertyName', 'Tanini Sepilok')
            ->where('invoice.allocations.0.shares.0.amount', '300.00')
            ->where('invoice.allocations.0.shares.1.propertyName', 'Tanini Kinabatangan')
            ->where('invoice.allocations.0.shares.1.amount', '500.00'));
});
