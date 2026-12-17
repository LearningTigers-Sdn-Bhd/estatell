<?php

use App\Actions\Packages\PayTrip;
use App\Actions\Packages\PayTripResult;
use App\Data\Packages\PayTripData;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentPurpose;
use App\Enums\SystemTransactionCode;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\TransactionCode;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TripSetup.php';

/**
 * A booked trip (Sepilok 1 night at 200.00, then TK02 at Kinabatangan at 1,400.00) with Room revenue codes and a
 * "Cash" method at both lodges.
 *
 * @return array{0: array<string, mixed>, 1: Reservation, 2: Reservation}
 */
function ptSetup(): array
{
    $setup = tripSetup();

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $setup[$lodge]->id]);
        $setup[$lodge.'Cash'] = PaymentMethod::factory()->create(['property_id' => $setup[$lodge]->id, 'name' => 'Cash', 'type' => PaymentMethodType::Cash, 'requires_reference' => false]);
    }

    $result = bookTrip($setup, tripData($setup));

    return [$setup, $result->lead->fresh(), $result->stays[0]->fresh()];
}

function ptPay(array $setup, Reservation $reservation, string $amount, ?string $key = null, string $actor = 'manager'): PayTripResult
{
    return app(PayTrip::class)($setup[$actor], $setup['sepilok'], $reservation, new PayTripData(
        paymentMethodId: $setup['sepilokCash']->id,
        amount: $amount,
        reference: null,
        idempotencyKey: $key ?? (string) Str::uuid(),
    ));
}

function ptBalance(array $setup, string $lodge, Reservation $reservation): string
{
    return (string) app(BookingSummary::class)->for($setup[$lodge]->fresh(), $reservation->fresh())->balanceDue;
}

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
        ->assertInertia(fn ($page) => $page->where('canPayTrip', true)->where('tripMoney.balanceDue', fn ($balance) => (float) $balance > 0));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.trip.payments.store', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]), [
            'payment_method_id' => $setup['sepilokCash']->id,
            'amount' => '50.00',
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertSessionHasNoErrors();

    expect(Payment::query()->count())->toBe(2);
});
