<?php

namespace App\Services\Packages;

use App\Actions\Packages\PayTripResult;
use App\Enums\PermissionEnum;
use App\Enums\ReservationStatus;
use App\Enums\SurchargeType;
use App\Models\PackageStay;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Plans one payment for a whole trip: what each live stay owes, its share, the method its lodge uses and who charges a
 * Fixed surcharge. `PayTrip` records the plan and `TripPaymentQuote` shows it, so the two never disagree. It writes
 * nothing. See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripPaymentPlanner
{
    public function __construct(
        private BookingSummary $bookingSummary,
        private TripLodges $tripLodges,
        private TripShareSplit $tripShareSplit,
        private TripLodgeMethod $tripLodgeMethod,
    ) {}

    /**
     * Refuses a trip with no live stay (`not_in_trip`), a lodge where the actor has no `payment.record`
     * (`trip_payment_access_denied`) and a lodge with no matching method (`trip_method_missing`). `$amount` is a decimal
     * string of 0 or more.
     */
    public function plan(User $actor, Property $property, Reservation $reservation, Trip $trip, PaymentMethod $method, string $amount): TripPaymentPlan
    {
        $links = PackageStay::query()->where('package_group_id', $trip->id)->with(['property', 'reservation'])->orderBy('leg_order')->get();
        $stays = [];

        foreach ($links as $link) {
            $stay = $link->reservation_id === $reservation->id ? $reservation : $link->reservation;

            $lodge = $link->property_id === $property->id ? $property : $link->property;
            $balance = BigDecimal::max(BigDecimal::zero(), BigDecimal::of($this->bookingSummary->for($lodge, $stay)->balanceDue ?? '0'));

            if ($stay->status === ReservationStatus::Cancelled && $balance->isZero()) {
                continue;
            }

            if (! $this->tripLodges->allows($actor, $property, $lodge, PermissionEnum::PaymentRecord)) {
                return TripPaymentPlan::refused(PayTripResult::REFUSAL_ACCESS_DENIED, $lodge->name);
            }

            $lodgeMethod = $this->tripLodgeMethod->at($lodge, $method);

            if ($lodgeMethod === null) {
                return TripPaymentPlan::refused(PayTripResult::REFUSAL_METHOD_MISSING, $lodge->name);
            }

            $stays[] = [
                'reservation' => $stay,
                'lodge' => $lodge,
                'method' => $lodgeMethod,
                'balance' => $balance,
            ];
        }

        if ($stays === []) {
            return TripPaymentPlan::refused(PayTripResult::REFUSAL_NOT_IN_TRIP);
        }

        $lead = $this->leadIndex($stays, $trip);
        $shares = $this->tripShareSplit->shares(BigDecimal::of($amount)->toScale(2, RoundingMode::Down), array_column($stays, 'balance'), $lead);

        return TripPaymentPlan::planned($stays, $shares, $lead, $this->feeIndex($stays, $shares, $lead));
    }

    /**
     * The lead stay, or the first live stay when the lead is cancelled: money above everything owed never goes to a
     * cancelled stay.
     *
     * @param  non-empty-list<array{reservation: Reservation, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
     */
    private function leadIndex(array $stays, Trip $trip): int
    {
        $live = array_filter($stays, fn (array $stay): bool => $stay['reservation']->status !== ReservationStatus::Cancelled);

        foreach ($live as $index => $stay) {
            if ($stay['reservation']->id === $trip->lead_reservation_id) {
                return $index;
            }
        }

        return array_key_first($live) ?? 0;
    }

    /**
     * The share that charges the Fixed surcharge: the lead's, or the largest one when the lead takes no share or its method
     * has no Fixed surcharge. Null when no lodge's method has one.
     *
     * @param  non-empty-list<array{reservation: Reservation, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
     * @param  list<BigDecimal>  $shares
     */
    private function feeIndex(array $stays, array $shares, int $lead): ?int
    {
        $fixed = array_filter($shares, fn (BigDecimal $share, int $index): bool => ! $share->isZero() && $stays[$index]['method']->surcharge_type === SurchargeType::Fixed, ARRAY_FILTER_USE_BOTH);

        return match (true) {
            $fixed === [] => null,
            isset($fixed[$lead]) => $lead,
            default => $this->tripShareSplit->largest($fixed),
        };
    }
}
