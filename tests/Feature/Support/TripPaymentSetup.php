<?php

use App\Actions\Packages\PayTrip;
use App\Actions\Packages\PayTripResult;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PayTripData;
use App\Enums\PaymentMethodType;
use App\Enums\SurchargeType;
use App\Enums\SystemTransactionCode;
use App\Models\ChargeItem;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\TransactionCode;
use App\Models\Trip;
use App\Services\Reservations\BookingSummary;
use Illuminate\Support\Str;

require_once __DIR__.'/TripSetup.php';

/**
 * A booked trip (Sepilok 1 night at 200.00, then TK02 at Kinabatangan at 1,400.00) with Room revenue codes and a
 * "Cash" method at both lodges.
 *
 * @param  (Closure(array<string, mixed>): list<PackageLegInputData>)|null  $legs
 * @return array{0: array<string, mixed>, 1: Reservation, 2: Reservation, 3?: Reservation}
 */
function ptSetup(?Closure $legs = null): array
{
    $setup = tripSetup();

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $setup[$lodge]->id]);
        $setup[$lodge.'Cash'] = PaymentMethod::factory()->create(['property_id' => $setup[$lodge]->id, 'name' => 'Cash', 'type' => PaymentMethodType::Cash, 'requires_reference' => false]);
    }

    $result = bookTrip($setup, tripData($setup, $legs === null ? null : $legs($setup)));

    return [$setup, $result->lead->fresh(), ...array_map(fn (Reservation $stay): Reservation => $stay->fresh(), $result->stays)];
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

/**
 * Give the method of each lodge the same fixed fee.
 *
 * @param  array<string, mixed>  $setup
 */
function ptFixedFee(array $setup, string $fee): void
{
    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        $setup[$lodge.'Cash']->forceFill([
            'surcharge_type' => SurchargeType::Fixed,
            'surcharge_value' => $fee,
            'surcharge_charge_item_id' => ChargeItem::factory()->create(['property_id' => $setup[$lodge]->id])->id,
        ])->save();
    }
}
