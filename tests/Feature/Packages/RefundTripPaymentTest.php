<?php

use App\Actions\Packages\RefundTripPayment;
use App\Actions\Packages\TripRefundResult;
use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RefundPayment;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Enums\FolioStatus;
use App\Enums\PaymentMethodType;
use App\Enums\SystemTransactionCode;
use App\Models\BusinessDate;
use App\Models\Folio;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\TransactionCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TripPaymentSetup.php';

/**
 * A trip with one whole trip payment of 800.00: 100.00 at Sepilok (the lead) and 700.00 at Kinabatangan.
 *
 * @return array{0: array<string, mixed>, 1: Reservation, 2: Reservation, 3: Payment, 4: Payment}
 */
function rtPaid(): array
{
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        TransactionCode::factory()->system(SystemTransactionCode::Refund)->create(['property_id' => $setup[$lodge]->id]);
    }

    [$sepilokShare, $kinabatanganShare] = ptPay($setup, $sepilokStay, '800.00')->payments;

    return [$setup, $sepilokStay, $kinabatanganStay, $sepilokShare, $kinabatanganShare];
}

/**
 * @return list<string> The amount of every refund, in order
 */
function rtRefunds(): array
{
    return Payment::query()->whereNotNull('refund_of_id')->orderBy('id')->pluck('amount')->all();
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $data
 */
function rtPost(array $setup, Payment $share, string $route, array $data = [], ?User $actor = null): TestResponse
{
    return test()->actingAs($actor ?? $setup['manager'])->post(route($route, [
        'property' => $setup['sepilok']->code,
        'reservation' => $share->folio->reservation_id,
        'folio' => $share->folio_id,
        'payment' => $share->id,
    ]), ['idempotency_key' => (string) Str::uuid(), ...$data]);
}

test('a refund of the whole trip payment is shared by what is left at each lodge', function () {
    [$setup, $sepilokStay, $kinabatanganStay, $share] = rtPaid();

    rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '80.01', 'scope' => 'whole_trip', 'notes' => 'Guest left early'])->assertSessionHasNoErrors();

    $refunds = Payment::query()->whereNotNull('refund_of_id')->orderBy('id')->get();

    expect(rtRefunds())->toBe(['10.01', '70.00'])
        ->and($refunds->pluck('property_id')->all())->toBe([$setup['sepilok']->id, $setup['kinabatangan']->id])
        ->and($refunds->pluck('payment_method_id')->all())->toBe([$setup['sepilokCash']->id, $setup['kinabatanganCash']->id])
        ->and($refunds->pluck('notes')->unique()->all())->toBe(['Guest left early'])
        ->and(ptBalance($setup, 'sepilok', $sepilokStay))->toBe('110.01')
        ->and(ptBalance($setup, 'kinabatangan', $kinabatanganStay))->toBe('770.00')
        ->and(Activity::query()->where('event', 'trip.refunded')->where('subject_id', $sepilokStay->id)->sole()->properties['amount'])->toBe('80.01');
});

test('a second refund follows what is left after a refund at one stay', function () {
    [$setup, , , $share, $otherShare] = rtPaid();
    app(RefundPayment::class)($setup['manager'], $otherShare, '600.00', null, (string) Str::uuid());

    // 100.00 is left at each lodge.
    rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '50.00', 'scope' => 'whole_trip'])->assertSessionHasNoErrors();

    expect(rtRefunds())->toBe(['600.00', '25.00', '25.00']);
});

test('a refund of this stay only leaves the other lodge alone', function () {
    [$setup, , , $share] = rtPaid();

    rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '40.00', 'scope' => 'this_stay'])->assertSessionHasNoErrors();

    expect(rtRefunds())->toBe(['40.00']);
});

test('an amount above what is left of the whole payment is refused on the amount', function () {
    [$setup, , , $share] = rtPaid();

    rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '800.01', 'scope' => 'whole_trip'])->assertSessionHasErrors('amount');

    expect(rtRefunds())->toBe([]);
});

test('a repeat with the same key refunds nothing twice', function () {
    [$setup, , , $share] = rtPaid();
    $key = (string) Str::uuid();
    $refund = fn (): TripRefundResult => app(RefundTripPayment::class)($setup['manager'], $setup['sepilok'], $share, '80.00', null, $key);

    $first = $refund();
    $again = $refund();

    expect(rtRefunds())->toBe(['10.00', '70.00'])
        ->and(array_map(fn (Payment $payment): int => $payment->id, $again->refunds))->toBe(array_map(fn (Payment $payment): int => $payment->id, $first->refunds))
        ->and(Activity::query()->where('event', 'trip.refunded')->count())->toBe(1);
});

test('a closed folio at one lodge refuses the whole refund and names the lodge', function () {
    [$setup, , , $share, $otherShare] = rtPaid();
    Folio::query()->whereKey($otherShare->folio_id)->update(['status' => FolioStatus::Closed, 'closed_at' => now()]);

    $response = rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '80.00', 'scope' => 'whole_trip'])->assertSessionHasErrors('form');

    expect($response->getSession()->get('errors')->first('form'))->toStartWith('Tanini Kinabatangan: ')
        ->and(rtRefunds())->toBe([])
        ->and(Activity::query()->where('event', 'trip.refunded')->exists())->toBeFalse();
});

test('another method goes to the same kind of method at each lodge', function () {
    [$setup, , , $share] = rtPaid();
    $methods = array_map(fn (string $lodge): PaymentMethod => PaymentMethod::factory()->create(['property_id' => $setup[$lodge]->id, 'name' => 'Maybank', 'type' => PaymentMethodType::BankTransfer]), ['sepilok', 'kinabatangan']);

    rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '80.00', 'scope' => 'whole_trip', 'payment_method_id' => $methods[0]->id, 'reason' => 'Guest asked for a transfer'])->assertSessionHasNoErrors();

    expect(Payment::query()->whereNotNull('refund_of_id')->orderBy('id')->pluck('payment_method_id')->all())->toBe([$methods[0]->id, $methods[1]->id]);
});

test('another method that one lodge does not have is refused', function () {
    [$setup, , , $share] = rtPaid();
    $method = PaymentMethod::factory()->create(['property_id' => $setup['sepilok']->id, 'name' => 'Maybank', 'type' => PaymentMethodType::BankTransfer]);

    $result = app(RefundTripPayment::class)($setup['manager'], $setup['sepilok'], $share, '80.00', null, (string) Str::uuid(), $method->id, 'Guest asked');

    expect([$result->refusal, $result->lodgeName])->toBe([TripRefundResult::REFUSAL_METHOD_MISSING, 'Tanini Kinabatangan'])
        ->and(rtRefunds())->toBe([]);
});

test('voiding any share voids the whole payment', function () {
    [$setup, $sepilokStay, $kinabatanganStay, $share] = rtPaid();

    rtPost($setup, $share, 'reservations.folios.payments.void')->assertSessionHasNoErrors();

    expect(rtRefunds())->toBe(['100.00', '700.00'])
        ->and(Payment::query()->where('voided', true)->count())->toBe(2)
        ->and(ptBalance($setup, 'sepilok', $sepilokStay))->toBe('200.00')
        ->and(ptBalance($setup, 'kinabatangan', $kinabatanganStay))->toBe('1400.00')
        ->and(Activity::query()->where('event', 'trip.payment_voided')->where('subject_id', $sepilokStay->id)->exists())->toBeTrue();
});

test('a void is refused at every lodge when one share cannot be voided', function (Closure $change, string $refusal) {
    [$setup, , , $share, $otherShare] = rtPaid();
    $change($setup, $otherShare);
    $before = rtRefunds();

    $result = app(RefundTripPayment::class)->void($setup['manager'], $setup['sepilok'], $share, (string) Str::uuid());

    expect([$result->refusal, $result->lodgeName])->toBe([$refusal, 'Tanini Kinabatangan'])
        ->and(rtRefunds())->toBe($before);
})->with([
    'it already has a refund' => [fn (array $setup, Payment $share) => app(RefundPayment::class)($setup['manager'], $share, '1.00', null, (string) Str::uuid()), PaymentResult::REFUSAL_VOID_HAS_REFUND],
    'its lodge is on the next business date' => [fn (array $setup, Payment $share) => BusinessDate::query()->where('property_id', $share->property_id)->update(['date' => '2026-10-15']), PaymentResult::REFUSAL_VOID_NOT_SAME_DAY],
]);

test('a user with no access at the other lodge can refund this stay only', function () {
    [$setup, $sepilokStay, , $share] = rtPaid();
    $sepilokOwner = $setup['sepilokOwner'];

    $row = collect($this->actingAs($sepilokOwner)->get(route('reservations.folio', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]))->inertiaProps('folio.rows'))->firstWhere('paymentId', $share->id);

    expect($row['tripPayment']['startsOn'])->toBe('this_stay');

    rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '80.00', 'scope' => 'whole_trip'], $sepilokOwner)->assertSessionHasErrors('form');
    expect(rtRefunds())->toBe([]);

    rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '80.00', 'scope' => 'this_stay'], $sepilokOwner)->assertSessionHasNoErrors();
    expect(rtRefunds())->toBe(['80.00']);
});

test('the payment row carries the whole payment, and offers no void once a share has a refund', function () {
    [$setup, $sepilokStay, $kinabatanganStay, $share, $otherShare] = rtPaid();
    $row = fn (): array => collect($this->actingAs($setup['manager'])->get(route('reservations.folio', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]))->inertiaProps('folio.rows'))->firstWhere('paymentId', $share->id);

    $before = $row();
    app(RefundPayment::class)($setup['manager'], $otherShare, '100.00', null, (string) Str::uuid());
    $after = $row();

    expect($before['actions'])->toBe(['refund', 'void'])
        ->and($before['tripPayment'])->toBe([
            'amount' => '800.00',
            'left' => '800.00',
            'startsOn' => 'whole_trip',
            'shares' => [
                ['propertyName' => 'Tanini Sepilok', 'reference' => $sepilokStay->reference, 'left' => '100.00', 'amount' => '100.00'],
                ['propertyName' => 'Tanini Kinabatangan', 'reference' => $kinabatanganStay->reference, 'left' => '700.00', 'amount' => '700.00'],
            ],
        ])
        ->and($after['actions'])->toBe(['refund'])
        ->and($after['tripPayment']['left'])->toBe('700.00');
});

test('the refund preview shows the parts the refund then records', function () {
    [$setup, , , $share] = rtPaid();

    $quote = rtPost($setup, $share, 'reservations.folios.payments.refunds.quote', ['amount' => '80.01'])->assertOk()->json();
    $refused = rtPost($setup, $share, 'reservations.folios.payments.refunds.quote', ['amount' => '900.00'])->assertOk()->json();

    expect(array_column($quote['shares'], 'amount'))->toBe(['10.01', '70.00'])
        ->and([$quote['total'], $quote['error']])->toBe(['80.01', null])
        ->and($refused['shares'])->toBe([])
        ->and($refused['error'])->toContain('more than what is left')
        ->and(rtRefunds())->toBe([]);
});

test('the refund preview is for a share of a trip payment only', function () {
    [$setup, , , $share] = rtPaid();
    $refund = app(RefundPayment::class)($setup['manager'], $share, '10.00', null, (string) Str::uuid())->payment;

    rtPost($setup, $refund, 'reservations.folios.payments.refunds.quote', ['amount' => '5.00'])->assertNotFound();
});

test('one form sent for the whole trip and then for this stay refunds once', function (bool $tripFirst) {
    [$setup, , , $share] = rtPaid();
    $key = (string) Str::uuid();
    $send = fn (bool $trip): TestResponse => rtPost($setup, $share, 'reservations.folios.payments.refunds.store', ['amount' => '80.00', 'scope' => $trip ? 'whole_trip' : 'this_stay', 'idempotency_key' => $key])->assertSessionHasNoErrors();

    $send($tripFirst);
    $before = rtRefunds();
    $second = $send(! $tripFirst);

    expect($before)->toBe($tripFirst ? ['10.00', '70.00'] : ['80.00'])
        ->and(rtRefunds())->toBe($before);
    $second->assertInertiaFlash('toast.type', 'warning');
})->with(['whole trip first' => true, 'this stay first' => false]);

test('two stays at one lodge are refunded and voided with the rest of the payment', function () {
    $leg = fn (array $setup, string $lodge, string $plan, string $from, string $to): PackageLegInputData => new PackageLegInputData(
        propertyId: $setup[$lodge]->id,
        arrivalDate: CarbonImmutable::parse($from),
        departureDate: CarbonImmutable::parse($to),
        lines: [new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2)],
        ratePlanId: $setup[$plan]->id,
    );
    [$setup, $lead] = ptSetup(fn (array $setup): array => [
        $leg($setup, 'sepilok', 'roomRate', '2026-10-20', '2026-10-21'),
        $leg($setup, 'kinabatangan', 'tk02', '2026-10-21', '2026-10-23'),
        $leg($setup, 'sepilok', 'roomRate', '2026-10-23', '2026-10-24'),
    ]);

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        TransactionCode::factory()->system(SystemTransactionCode::Refund)->create(['property_id' => $setup[$lodge]->id]);
    }

    $refunded = ptPay($setup, $lead, '900.00')->payments;
    $voided = ptPay($setup, $lead, '900.00')->payments;

    rtPost($setup, $refunded[0], 'reservations.folios.payments.refunds.store', ['amount' => '90.00', 'scope' => 'whole_trip'])->assertSessionHasNoErrors();
    rtPost($setup, $voided[0], 'reservations.folios.payments.void')->assertSessionHasNoErrors();

    expect(rtRefunds())->toBe(['10.00', '70.00', '10.00', '100.00', '700.00', '100.00']);
});

test('support access never refunds or voids across the trip, and needs the money switch for this stay', function (bool $allowed) {
    [$setup, , , $share] = rtPaid();
    PropertySetting::query()->updateOrCreate(['property_id' => $setup['sepilok']->id], ['allow_support_money_corrections' => $allowed]);
    $setup['sepilok']->forceFill(['status' => 'live'])->save();
    $support = User::factory()->admin()->create();
    $this->actingAs($support)->post(route('view-as.store', $setup['sepilok']->code), ['user' => $setup['manager']->id, 'reason' => 'support'])->assertRedirect();
    $send = fn (string $route, array $data = []): TestResponse => $this->post(route($route, [
        'property' => $setup['sepilok']->code, 'reservation' => $share->folio->reservation_id, 'folio' => $share->folio_id, 'payment' => $share->id,
    ]), ['idempotency_key' => (string) Str::uuid(), ...$data]);

    $send('reservations.folios.payments.refunds.store', ['amount' => '80.00', 'scope' => 'whole_trip']);
    $send('reservations.folios.payments.void');
    expect(rtRefunds())->toBe([]);

    $send('reservations.folios.payments.refunds.store', ['amount' => '80.00', 'scope' => 'this_stay']);
    expect(rtRefunds())->toBe($allowed ? ['80.00'] : []);
})->with(['switch on' => true, 'switch off' => false]);
