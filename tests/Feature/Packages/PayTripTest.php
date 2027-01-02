<?php

use App\Actions\Folio\CreateFolio;
use App\Actions\Packages\PayTrip;
use App\Actions\Packages\PayTripResult;
use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RecordPayment;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Packages\PayTripData;
use App\Data\Packages\TripMoneyData;
use App\Data\Payments\NewPaymentData;
use App\Enums\DocumentType;
use App\Enums\FolioType;
use App\Enums\PaymentPurpose;
use App\Enums\PermissionEnum;
use App\Enums\ReservationStatus;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\BusinessDate;
use App\Models\DocumentSequence;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PackageStay;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\Trip;
use App\Services\Concierge\ConciergeDocuments;
use App\Services\Packages\TripInvoice;
use App\Services\Packages\TripSummary;
use App\Services\Payments\PaymentReceipt;
use App\Services\Payments\ReceiptShare;
use App\Services\Property\PrintProfile;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../Support/TripPaymentSetup.php';

test('paying the whole trip balance pays each stay in full at its own lodge', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    $total = (string) BigDecimal::of(ptBalance($setup, 'sepilok', $sepilokStay))->plus(ptBalance($setup, 'kinabatangan', $kinabatanganStay));

    $result = ptPay($setup, $sepilokStay, $total);

    expect($result->isRefused())->toBeFalse()
        ->and($result->payments)->toHaveCount(2)
        ->and(ptBalance($setup, 'sepilok', $sepilokStay))->toBe('0.00')
        ->and(ptBalance($setup, 'kinabatangan', $kinabatanganStay))->toBe('0.00')
        ->and(Payment::query()->where('property_id', $setup['kinabatangan']->id)->sole()->payment_method_id)->toBe($setup['kinabatanganCash']->id)
        ->and(Payment::query()->pluck('purpose')->unique()->all())->toBe([PaymentPurpose::Advance])
        ->and(Activity::query()->where('event', 'trip.paid')->where('subject_id', $sepilokStay->id)->exists())->toBeTrue();
});

test('a part payment is shared by balance, with the rounding cents on the lead', function () {
    [$setup, $sepilokStay] = ptSetup();

    ptPay($setup, $sepilokStay, '100.01');

    $sepilokShare = (string) Payment::query()->where('property_id', $setup['sepilok']->id)->sole()->amount;
    $kinabatanganShare = (string) Payment::query()->where('property_id', $setup['kinabatangan']->id)->sole()->amount;
    // 200.00 and 1,400.00 owed: 1/8 and 7/8 of 100.01 is 12.50125 and 87.50875, so 12.50 and 87.50, and the cent to the lead.
    expect($sepilokShare)->toBe('12.51')
        ->and($kinabatanganShare)->toBe('87.50');
});

test('an amount above the trip balance leaves the extra on the lead', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();

    ptPay($setup, $sepilokStay, '2000.00');

    expect(ptBalance($setup, 'kinabatangan', $kinabatanganStay))->toBe('0.00')
        ->and((float) ptBalance($setup, 'sepilok', $sepilokStay))->toBeLessThan(0.0);
});

test('a repeat with the same key records nothing twice', function () {
    [$setup, $sepilokStay] = ptSetup();
    $key = (string) Str::uuid();

    ptPay($setup, $sepilokStay, '100.00', $key);
    ptPay($setup, $sepilokStay, '100.00', $key);

    expect(Payment::query()->count())->toBe(2);
});

test('paying is refused, writing nothing, when a lodge has no matching method', function () {
    [$setup, $sepilokStay] = ptSetup();
    $setup['kinabatanganCash']->forceFill(['active' => false])->save();

    $result = ptPay($setup, $sepilokStay, '100.00');

    expect($result->refusal)->toBe(PayTripResult::REFUSAL_METHOD_MISSING)
        ->and($result->lodgeName)->toBe('Tanini Kinabatangan')
        ->and(Payment::query()->count())->toBe(0);
});

test('the Trip card offers Pay the trip and the route records it', function () {
    [$setup, $sepilokStay] = ptSetup();

    $this->actingAs($setup['manager'])
        ->get(route('reservations.show', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]))
        ->assertInertia(fn ($page) => $page->where('canPayTrip', true)->where('tripMoney.amountToPay', fn ($balance) => (float) $balance > 0));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.trip.payments.store', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]), [
            'payment_method_id' => $setup['sepilokCash']->id,
            'amount' => '50.00',
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertSessionHasNoErrors();

    expect(Payment::query()->count())->toBe(2);
});

test('every share takes one receipt number from the trip lodge', function () {
    [$setup, $sepilokStay] = ptSetup();
    $kinabatanganPrefix = $setup['kinabatangan']->fresh()->document_prefix;

    ptPay($setup, $sepilokStay, '100.00');
    ptPay($setup, $sepilokStay, '100.00');

    $payments = Payment::query()->orderBy('id')->get();
    $numbers = $payments->pluck('receipt_number')->unique()->values();

    expect($payments)->toHaveCount(4)
        ->and($numbers)->toHaveCount(2)
        ->and($numbers->every(fn (string $number): bool => str_starts_with($number, $setup['sepilok']->fresh()->document_prefix.'-') && ! str_starts_with($number, $kinabatanganPrefix.'-')))->toBeTrue()
        ->and($payments->pluck('trip_id')->unique()->all())->toBe([$sepilokStay->packageStay->package_group_id]);
});

test('a trip that returns to a lodge keeps one receipt number for both of its stays there', function () {
    $stay = fn (array $setup, string $lodge, string $plan, string $from, string $to): PackageLegInputData => new PackageLegInputData(
        propertyId: $setup[$lodge]->id,
        arrivalDate: CarbonImmutable::parse($from),
        departureDate: CarbonImmutable::parse($to),
        lines: [new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2)],
        ratePlanId: $setup[$plan]->id,
    );
    [$setup, $lead] = ptSetup(fn (array $setup): array => [
        $stay($setup, 'sepilok', 'roomRate', '2026-10-20', '2026-10-21'),
        $stay($setup, 'kinabatangan', 'tk02', '2026-10-21', '2026-10-23'),
        $stay($setup, 'sepilok', 'roomRate', '2026-10-23', '2026-10-24'),
    ]);

    $result = ptPay($setup, $lead, '1800.00');

    expect($result->isRefused())->toBeFalse()
        ->and(Payment::query()->orderBy('id')->pluck('amount')->all())->toBe(['200.00', '1400.00', '200.00'])
        ->and(Payment::query()->distinct()->count('receipt_number'))->toBe(1);
});

test('the shares follow what each stay owes with its own taxes', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    $roomCode = TransactionCode::query()->where('property_id', $setup['sepilok']->id)->where('system_key', SystemTransactionCode::RoomRevenue->value)->sole();
    Tax::factory()->for($setup['sepilok'])->create(['rate' => '8.00'])->applicableTransactionCodes()->attach($roomCode);

    // 216.00 with tax at one lodge and 1,400.00 without at the other.
    ptPay($setup, $sepilokStay, '161.60');

    expect((string) Payment::query()->where('property_id', $setup['sepilok']->id)->sole()->amount)->toBe('21.60')
        ->and((string) Payment::query()->where('property_id', $setup['kinabatangan']->id)->sole()->amount)->toBe('140.00')
        ->and(ptBalance($setup, 'sepilok', $sepilokStay))->toBe('194.40')
        ->and(ptBalance($setup, 'kinabatangan', $kinabatanganStay))->toBe('1260.00');
});

test('a repeat records nothing twice when the lead owed nothing the first time', function () {
    [$setup, $sepilokStay] = ptSetup();
    app(RecordPayment::class)($setup['manager'], $sepilokStay, null, $sepilokStay->units()->sole(), new NewPaymentData($setup['sepilokCash']->id, PaymentPurpose::Advance, '200.00', null, (string) Str::uuid()));
    $key = (string) Str::uuid();

    $first = ptPay($setup, $sepilokStay, '1400.00', $key);
    $again = ptPay($setup, $sepilokStay, '1400.00', $key);

    expect(Payment::query()->count())->toBe(2)
        ->and(array_map(fn (Payment $payment): int => $payment->id, $again->payments))->toBe(array_map(fn (Payment $payment): int => $payment->id, $first->payments))
        ->and(Activity::query()->where('event', 'trip.paid')->count())->toBe(1);
});

test('a fixed fee is charged once for the whole payment, at the trip lodge', function () {
    [$setup, $sepilokStay] = ptSetup();
    ptFixedFee($setup, '5.00');

    ptPay($setup, $sepilokStay, '1600.00');

    expect((string) Payment::query()->sum('amount'))->toBe('1605.00')
        ->and(Payment::query()->whereNotNull('surcharge_line_id')->sole()->property_id)->toBe($setup['sepilok']->id);
});

test('a fixed fee goes with the largest share when the trip lodge takes none', function () {
    [$setup, $sepilokStay] = ptSetup();
    app(RecordPayment::class)($setup['manager'], $sepilokStay, null, $sepilokStay->units()->sole(), new NewPaymentData($setup['sepilokCash']->id, PaymentPurpose::Advance, '200.00', null, (string) Str::uuid()));
    ptFixedFee($setup, '5.00');

    ptPay($setup, $sepilokStay, '1400.00');

    expect((string) Payment::query()->whereNotNull('surcharge_line_id')->sole()->amount)->toBe('1405.00')
        ->and(Payment::query()->whereNotNull('surcharge_line_id')->sole()->property_id)->toBe($setup['kinabatangan']->id);
});

test('a refused share gives the receipt number back', function () {
    [$setup, $sepilokStay] = ptSetup();
    BusinessDate::query()->where('property_id', $setup['kinabatangan']->id)->delete();

    $refused = ptPay($setup, $sepilokStay, '100.00');

    expect($refused->isRefused())->toBeTrue()
        ->and($refused->lodgeName)->toBe('Tanini Kinabatangan')
        ->and(Payment::query()->count())->toBe(0)
        ->and(DocumentSequence::query()->where('property_id', $setup['sepilok']->id)->where('type', DocumentType::Receipt)->exists())->toBeFalse();
});

test('the receipt of any share is the one receipt of the whole payment, on the trip lodge letterhead', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    ptFixedFee($setup, '5.00');
    ptPay($setup, $sepilokStay, '800.00');
    [$sepilokShare, $kinabatanganShare] = Payment::query()->orderBy('id')->get()->all();

    $receipt = app(PaymentReceipt::class)->forPayment($kinabatanganShare);
    $html = view('pdf.receipt', ['receipt' => $receipt, 'print' => app(PrintProfile::class)->for($receipt->issuer)])->render();

    $fromLead = app(PaymentReceipt::class)->forPayment($sepilokShare);

    expect([$fromLead->receiptNumber, $fromLead->total, $fromLead->issuer->id])->toBe([$receipt->receiptNumber, $receipt->total, $receipt->issuer->id])
        ->and($fromLead->shares)->toEqual($receipt->shares)
        ->and($receipt->issuer->id)->toBe($setup['sepilok']->id)
        ->and($receipt->trip)->toBe('21–24 Oct 2026 · 2 properties')
        ->and(array_map(fn (ReceiptShare $share): array => [$share->propertyName, $share->reservationReference, $share->amount], $receipt->shares))->toBe([
            [$setup['sepilok']->name, $sepilokStay->reference, '100.00'],
            [$setup['kinabatangan']->name, $kinabatanganStay->reference, '700.00'],
        ])
        ->and([$receipt->amountPaid, $receipt->surcharge, $receipt->total])->toBe(['800.00', '5.00', '805.00'])
        ->and($html)->toContain('This payment covers')->toContain($kinabatanganStay->reference)->toContain('805.00')
        ->not->toContain(__('Folio'));
});

test('a receipt opens from the other lodge and shows the trip lodge number', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    ptPay($setup, $sepilokStay, '800.00');
    $share = Payment::query()->where('property_id', $setup['kinabatangan']->id)->sole();

    $response = $this->actingAs($setup['manager'])
        ->get(route('reservations.folios.payments.receipt', ['property' => $setup['kinabatangan']->code, 'reservation' => $kinabatanganStay->id, 'folio' => $share->folio_id, 'payment' => $share->id]))
        ->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('receipt-'.$share->receipt_number.'.pdf')
        ->and($share->receipt_number)->toStartWith($setup['sepilok']->fresh()->document_prefix.'-');
});

test('the guest page names a trip receipt with the whole amount', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    ptPay($setup, $sepilokStay, '800.00');
    $share = Payment::query()->where('property_id', $setup['sepilok']->id)->sole();

    $labels = array_map(fn ($link): string => $link->label, app(ConciergeDocuments::class)->links($sepilokStay->units()->sole(), 'token'));

    expect($labels)->toContain('Receipt '.$share->receipt_number.' (800.00)');
});

test('the trip proforma prints one row for each whole trip payment, and a lodge alone prints its own share', function () {
    [$setup, $sepilokStay] = ptSetup();
    ptPay($setup, $sepilokStay, '800.00');
    ptPay($setup, $sepilokStay, '80.00');

    $trip = app(TripSummary::class)->for($setup['sepilok'], $sepilokStay->fresh());
    $alone = app(BookingSummary::class)->for($setup['sepilok'], $sepilokStay->fresh());

    expect(array_column($trip->payments, 'amount'))->toBe(['-800.00', '-80.00'])
        ->and(array_column($trip->payments, 'receiptNumber'))->toBe(Payment::query()->orderBy('id')->pluck('receipt_number')->unique()->values()->all())
        ->and($trip->paid)->toBe('880.00')
        ->and(array_column($alone->payments, 'amount'))->toBe(['-100.00', '-10.00']);
});

test('payments outside a whole trip payment keep their own rows', function () {
    [$setup, $sepilokStay] = ptSetup();

    foreach (['20.00', '30.00'] as $amount) {
        app(RecordPayment::class)($setup['manager'], $sepilokStay, null, $sepilokStay->units()->sole(), new NewPaymentData($setup['sepilokCash']->id, PaymentPurpose::Advance, $amount, null, (string) Str::uuid()));
    }

    expect(array_column(app(TripSummary::class)->for($setup['sepilok'], $sepilokStay->fresh())->payments, 'amount'))->toBe(['-20.00', '-30.00'])
        ->and(app(PaymentReceipt::class)->forPayment(Payment::query()->orderBy('id')->firstOrFail())->shares)->toBe([]);
});

test('the trip invoice prints one row for a whole trip payment', function () {
    [$setup, $sepilokStay] = ptSetup();
    ptPay($setup, $sepilokStay, '800.00');
    $trip = Trip::query()->sole();
    $trip->forceFill(['invoice_number' => 'INV-1', 'invoiced_at' => now()])->save();

    $invoice = app(TripInvoice::class)->for($trip);

    expect(array_column($invoice->payments, 'amount'))->toBe(['-800.00'])
        ->and($invoice->payments[0]->receiptNumber)->toBe(Payment::query()->orderBy('id')->value('receipt_number'));
});

/**
 * Ask for the preview of a whole trip payment from the Sepilok stay.
 *
 * @param  array<string, mixed>  $setup
 */
function ptQuote(array $setup, Reservation $reservation, string $amount): TestResponse
{
    return test()->actingAs($setup['manager'])->postJson(route('reservations.trip.payments.quote', ['property' => $setup['sepilok']->code, 'reservation' => $reservation->id]), [
        'payment_method_id' => $setup['sepilokCash']->id,
        'amount' => $amount,
    ]);
}

/**
 * The start of Pay for on the folio tab of a stay.
 *
 * @param  array<string, mixed>  $setup
 */
function ptPayForStart(array $setup, Reservation $reservation, ?int $folioId = null, string $actor = 'manager'): ?string
{
    return test()->actingAs($setup[$actor])
        ->get(route('reservations.folio', ['property' => $setup['sepilok']->code, 'reservation' => $reservation->id, 'folio' => $folioId]))
        ->assertOk()
        ->inertiaProps('folio.tripPaymentStart');
}

test('the preview shows the shares and total that the payment then records', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    ptFixedFee($setup, '5.00');

    $quote = ptQuote($setup, $sepilokStay, '100.01')->assertOk()->json();

    expect(Payment::query()->count())->toBe(0)
        ->and($quote['shares'])->toBe([
            ['propertyName' => $setup['sepilok']->name, 'reference' => $sepilokStay->reference, 'owes' => '200.00', 'amount' => '12.51'],
            ['propertyName' => $setup['kinabatangan']->name, 'reference' => $kinabatanganStay->reference, 'owes' => '1400.00', 'amount' => '87.50'],
        ])
        ->and([$quote['surcharge'], $quote['total'], $quote['extra'], $quote['error']])->toBe(['5.00', '105.01', null, null]);

    ptPay($setup, $sepilokStay, '100.01');

    expect((string) Payment::query()->sum('amount'))->toBe('105.01');
});

test('the preview says where money above everything owed stays', function () {
    [$setup, $sepilokStay] = ptSetup();

    $quote = ptQuote($setup, $sepilokStay, '1700.00')->json();

    expect([$quote['extra'], $quote['extraPropertyName']])->toBe(['100.00', $setup['sepilok']->name])
        ->and(array_column($quote['shares'], 'amount'))->toBe(['300.00', '1400.00']);
});

test('the preview refuses with a message', function (Closure $break, string $amount, string $message) {
    [$setup, $sepilokStay] = ptSetup();
    $break($setup);

    $quote = ptQuote($setup, $sepilokStay, $amount)->assertOk()->json();

    expect($quote['error'])->toContain($message)
        ->and($quote['shares'])->toBe([])
        ->and($quote['total'])->toBeNull();
})->with([
    'an amount of 0' => [fn (array $setup) => null, '0', 'greater than 0'],
    'an amount that is not a number' => [fn (array $setup) => null, 'abc', 'greater than 0'],
    'a lodge without the method' => [fn (array $setup) => $setup['kinabatanganCash']->forceFill(['active' => false])->save(), '100.00', 'Tanini Kinabatangan has no active payment method'],
]);

test('the preview needs a method of this lodge and the permission', function () {
    [$setup, $sepilokStay] = ptSetup();
    $url = route('reservations.trip.payments.quote', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]);

    $this->actingAs($setup['manager'])->postJson($url, ['payment_method_id' => $setup['kinabatanganCash']->id, 'amount' => '10.00'])->assertNotFound();

    setPermissionsTeamId($setup['sepilok']->id);
    Role::query()->whereHas('permissions', fn ($query) => $query->where('name', PermissionEnum::PaymentRecord->value))->get()
        ->each(fn (Role $role) => $role->revokePermissionTo(PermissionEnum::PaymentRecord->value));

    $this->actingAs($setup['manager']->fresh())->postJson($url, ['payment_method_id' => $setup['sepilokCash']->id, 'amount' => '10.00'])->assertForbidden();
});

test('the day the money came in is kept on every share', function () {
    [$setup, $sepilokStay] = ptSetup();
    BusinessDate::query()->update(['date' => '2026-10-10']);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.trip.payments.store', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]), [
            'payment_method_id' => $setup['sepilokCash']->id,
            'amount' => '50.00',
            'received_on' => '2026-10-07',
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertSessionHasNoErrors();

    expect(Payment::query()->get()->map(fn (Payment $payment): string => $payment->received_on->toDateString())->all())->toBe(['2026-10-07', '2026-10-07']);
});

test('a lodge whose business date is behind takes its own date for its share', function () {
    [$setup, $sepilokStay] = ptSetup();
    BusinessDate::query()->where('property_id', $setup['sepilok']->id)->update(['date' => '2026-10-10']);
    BusinessDate::query()->where('property_id', $setup['kinabatangan']->id)->update(['date' => '2026-10-09']);

    $result = app(PayTrip::class)($setup['manager'], $setup['sepilok'], $sepilokStay, new PayTripData($setup['sepilokCash']->id, '100.00', null, (string) Str::uuid(), receivedOn: '2026-10-10'));

    expect($result->isRefused())->toBeFalse()
        ->and(array_map(fn (Payment $payment): string => $payment->received_on->toDateString(), $result->payments))->toBe(['2026-10-10', '2026-10-09']);
});

test('a day after the business date is refused and records nothing', function () {
    [$setup, $sepilokStay] = ptSetup();
    BusinessDate::query()->update(['date' => '2026-10-10']);

    $result = app(PayTrip::class)($setup['manager'], $setup['sepilok'], $sepilokStay, new PayTripData($setup['sepilokCash']->id, '100.00', null, (string) Str::uuid(), receivedOn: '2026-10-11'));

    expect($result->refusal)->toBe(PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE)
        ->and(Payment::query()->count())->toBe(0);
});

test('Record payment starts on the whole trip on the folio that holds the stay\'s bill', function () {
    [$setup, $sepilokStay] = ptSetup();
    $unit = Folio::factory()->create(['property_id' => $setup['sepilok']->id, 'reservation_id' => $sepilokStay->id, 'reservation_unit_id' => $sepilokStay->units()->sole()->id, 'type' => FolioType::Unit]);
    $sepilokStay->units()->update(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]);

    expect(ptPayForStart($setup, $sepilokStay, $unit->id))->toBe('whole_trip');

    $master = Folio::factory()->master()->create(['property_id' => $setup['sepilok']->id, 'reservation_id' => $sepilokStay->id]);

    expect(ptPayForStart($setup, $sepilokStay, $master->id))->toBe('whole_trip')
        ->and(ptPayForStart($setup, $sepilokStay, $unit->id))->toBe('this_stay');
});

test('Record payment starts on this stay when the other lodge is closed to the user', function () {
    [$setup, $sepilokStay] = ptSetup();

    expect(ptPayForStart($setup, $sepilokStay, actor: 'frontDesk'))->toBe('this_stay');
});

test('Record payment does not ask what it pays for without another live stay or after the trip invoice', function (Closure $change) {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    $change($sepilokStay, $kinabatanganStay);

    expect(ptPayForStart($setup, $sepilokStay))->toBeNull();
})->with([
    'the other stay is cancelled' => [fn (Reservation $lead, Reservation $other) => $other->forceFill(['status' => ReservationStatus::Cancelled])->save()],
    'the trip is invoiced' => [fn (Reservation $lead, Reservation $other) => Trip::query()->sole()->forceFill(['invoice_number' => 'INV-1', 'invoiced_at' => now()])->save()],
    'the booking is in no trip' => [fn (Reservation $lead, Reservation $other) => PackageStay::query()->delete()],
]);

/**
 * The amount the trip forms start with, from the reservation page.
 *
 * @param  array<string, mixed>  $setup
 */
function ptAmountToPay(array $setup, Reservation $reservation): string
{
    return test()->actingAs($setup['manager'])
        ->get(route('reservations.show', ['property' => $setup['sepilok']->code, 'reservation' => $reservation->id]))
        ->assertOk()
        ->inertiaProps('tripMoney.amountToPay');
}

test('the fee of a cancelled stay is part of the amount to pay, and paying it clears every stay', function () {
    [$setup, $lead, $cancelled, $last, $feeFolio] = ptCancelledWithFee();

    expect(ptAmountToPay($setup, $lead))->toBe('500.00')
        ->and(ptQuote($setup, $lead, '500.00')->json('extra'))->toBeNull();

    $result = ptPay($setup, $lead, '500.00');

    expect($result->refusal)->toBeNull()
        ->and(array_map(fn (Payment $payment): string => $payment->amount, $result->payments))->toBe(['200.00', '100.00', '200.00'])
        ->and($result->payments[1]->folio_id)->toBe($feeFolio->id)
        ->and([ptBalance($setup, 'sepilok', $lead), ptBalance($setup, 'kinabatangan', $cancelled), ptBalance($setup, 'sepilok', $last)])->toBe(['0.00', '0.00', '0.00']);
});

test('a cancelled stay that owes nothing takes no share and needs no method', function () {
    [$setup, $lead, , , $feeFolio] = ptCancelledWithFee();
    FolioLine::factory()->create(['folio_id' => $feeFolio->id, 'kind' => TransactionKind::Charge, 'amount' => '-100.00']);
    $setup['kinabatanganCash']->forceFill(['active' => false])->save();

    expect(ptQuote($setup, $lead, '400.00')->json('shares.*.amount'))->toBe(['200.00', '200.00']);
});

test('money above everything owed never goes to a cancelled lead', function () {
    [$setup, $lead, $other] = ptSetup();
    $lead->units()->sole()->forceFill(['status' => UnitStatus::Cancelled])->save();
    $lead->forceFill(['status' => ReservationStatus::Cancelled])->save();
    ptRoomFolio($lead, '100.00');

    $quote = ptQuote($setup, $lead, '1550.00')->json();

    expect(array_column($quote['shares'], 'amount'))->toBe(['100.00', '1450.00'])
        ->and($quote['extraPropertyName'])->toBe('Tanini Kinabatangan');
});

test('a stay in credit does not lower the amount that pays every other stay', function () {
    [$setup, $lead, $other] = ptSetup();
    app(RecordPayment::class)($setup['manager'], $lead, null, $lead->units()->sole(), new NewPaymentData(paymentMethodId: $setup['sepilokCash']->id, purpose: PaymentPurpose::Advance, amount: '300.00', reference: null, idempotencyKey: (string) Str::uuid()));

    expect(ptAmountToPay($setup, $lead))->toBe('1400.00');

    ptPay($setup, $lead, '1400.00');

    expect(ptBalance($setup, 'kinabatangan', $other))->toBe('0.00');
});

test('a checked-out stay takes its share on its open room folio', function () {
    [$setup, $lead, $other] = ptSetup();
    $unit = $lead->units()->sole();
    $folio = app(CreateFolio::class)($lead, $unit);
    $unit->forceFill(['status' => UnitStatus::CheckedOut, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()])->save();

    $result = ptPay($setup, $lead, '2000.00');

    expect($result->refusal)->toBeNull()
        ->and($result->payments[0]->folio_id)->toBe($folio->id)
        ->and(ptBalance($setup, 'kinabatangan', $other))->toBe('0.00');
});

test('one form sent for the whole trip and then for this stay records one payment', function (bool $tripFirst) {
    [$setup, $lead] = ptSetup();
    $unit = $lead->units()->sole();
    $folio = app(CreateFolio::class)($lead, $unit);
    $key = (string) Str::uuid();
    $route = fn (string $name, array $more = []): string => route($name, ['property' => $setup['sepilok']->code, 'reservation' => $lead->id, ...$more]);
    $send = fn (bool $trip): TestResponse => $this->actingAs($setup['manager'])->post(
        $trip ? $route('reservations.trip.payments.store') : $route('reservations.folios.payments.store', ['folio' => $folio->id]),
        ['payment_method_id' => $setup['sepilokCash']->id, 'purpose' => 'advance', 'amount' => '80.00', 'idempotency_key' => $key],
    );

    $send($tripFirst)->assertSessionHasNoErrors();
    $before = Payment::query()->orderBy('id')->pluck('amount')->all();
    $second = $send(! $tripFirst)->assertSessionHasNoErrors();

    expect($before)->toBe($tripFirst ? ['10.00', '70.00'] : ['80.00'])
        ->and(Payment::query()->orderBy('id')->pluck('amount')->all())->toBe($before);
    $second->assertInertiaFlash('toast.type', 'warning');
})->with(['whole trip first' => true, 'this stay first' => false]);

test('a whole trip form sent again for a stay that took no share records nothing more', function () {
    [$setup, $lead] = ptSetup();
    $unit = $lead->units()->sole();
    $key = (string) Str::uuid();
    app(RecordPayment::class)($setup['manager'], $lead, null, $unit, new NewPaymentData(paymentMethodId: $setup['sepilokCash']->id, purpose: PaymentPurpose::Advance, amount: '200.00', reference: null, idempotencyKey: (string) Str::uuid()));
    ptPay($setup, $lead, '100.00', $key);

    app(RecordPayment::class)($setup['manager'], $lead, null, $unit, new NewPaymentData(paymentMethodId: $setup['sepilokCash']->id, purpose: PaymentPurpose::Advance, amount: '100.00', reference: null, idempotencyKey: $key));

    expect(Payment::query()->orderBy('id')->pluck('amount')->all())->toBe(['200.00', '100.00']);
});

test('an overpaid live stay shows in credit, and the other stay still owes its own balance', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    $method = $setup['sepilokCash'];
    app(RecordPayment::class)($setup['manager'], $sepilokStay, null, $sepilokStay->units()->sole(), new NewPaymentData(paymentMethodId: $method->id, purpose: PaymentPurpose::Advance, amount: '500.00', reference: null, idempotencyKey: (string) Str::uuid()));

    $trip = app(TripSummary::class)->for($setup['sepilok']->fresh(), $sepilokStay->fresh());
    $money = TripMoneyData::fromSummary($trip);
    ptPay($setup, $sepilokStay->fresh(), $money->amountToPay);

    expect($money->amountToPay)->toBe(ptBalance($setup, 'kinabatangan', $kinabatanganStay) === '0.00' ? '1400.00' : 'the Kinabatangan stay is not paid')
        ->and($money->credits)->toHaveCount(1)
        ->and($money->credits[0]->isRefund)->toBeFalse()
        ->and($money->credits[0]->amount)->toBe('300.00')
        ->and((string) BigDecimal::of($money->total)->minus($money->paid)->plus('300.00'))->toBe($money->amountToPay)
        ->and($trip->balanceDue)->toBe('1100.00');
});

test('a trip with every booking cancelled and nothing owed takes no payment', function () {
    [$setup, $sepilokStay] = ptSetup();
    ReservationUnit::query()->update(['status' => UnitStatus::Cancelled]);
    Reservation::query()->update(['status' => ReservationStatus::Cancelled]);

    expect(ptPay($setup, $sepilokStay->fresh(), '50.00')->refusal)->toBe(PayTripResult::REFUSAL_NOTHING_DUE)
        ->and(Payment::query()->count())->toBe(0);
});
