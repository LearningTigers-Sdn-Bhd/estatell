<?php

namespace App\Services\Packages;

use App\Actions\Packages\PayTripResult;
use App\Enums\EventStatus;
use App\Enums\PermissionEnum;
use App\Enums\ReservationStatus;
use App\Enums\SurchargeType;
use App\Models\Event;
use App\Models\PackageStay;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\Events\EventBookingSummary;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Plans one payment for a whole trip: what each live stay and day trip owes, its share, the method its lodge uses and who charges a
 * Fixed surcharge. `PayTrip` records the plan and `TripPaymentQuote` shows it, so the two never disagree. It writes
 * nothing. See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripPaymentPlanner
{
    public function __construct(
        private BookingSummary $bookingSummary,
        private EventBookingSummary $eventBookingSummary,
        private TripLodges $tripLodges,
        private TripShareSplit $tripShareSplit,
        private TripLodgeMethod $tripLodgeMethod,
    ) {}

    /**
     * The stays come first, in the order of the trip, then the day trips. A cancelled booking takes a share only while it
     * owes something. Refuses a trip with no live booking and nothing owed (`trip_nothing_due`), a lodge where the actor has no `payment.record`
     * (`trip_payment_access_denied`) and a lodge with no matching method (`trip_method_missing`). `$amount` is a decimal
     * string of 0 or more.
     */
    public function plan(User $actor, Property $property, Reservation $reservation, Trip $trip, PaymentMethod $method, string $amount): TripPaymentPlan
    {
        $links = PackageStay::query()->where('package_group_id', $trip->id)->with(['property', 'reservation'])->orderBy('leg_order')->get();
        $dayTrips = Event::query()->where('trip_id', $trip->id)->with('property')->orderBy('id')->get();
        $stays = [];

        foreach ([...$links->all(), ...$dayTrips->all()] as $part) {
            $booking = match (true) {
                $part instanceof Event => $part,
                $part->reservation_id === $reservation->id => $reservation,
                default => $part->reservation,
            };
            $lodge = $part->property_id === $property->id ? $property : $part->property;
            $summary = $booking instanceof Event ? $this->eventBookingSummary->for($lodge, $booking) : $this->bookingSummary->for($lodge, $booking);
            $balance = BigDecimal::max(BigDecimal::zero(), BigDecimal::of($summary->balanceDue ?? '0'));

            if ($this->isCancelled($booking) && $balance->isZero()) {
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
                'booking' => $booking,
                'lodge' => $lodge,
                'method' => $lodgeMethod,
                'balance' => $balance,
            ];
        }

        if ($stays === []) {
            return TripPaymentPlan::refused(PayTripResult::REFUSAL_NOTHING_DUE);
        }

        $lead = $this->leadIndex($stays, $trip);
        $shares = $this->tripShareSplit->shares(BigDecimal::of($amount)->toScale(2, RoundingMode::Down), array_column($stays, 'balance'), $lead);

        return TripPaymentPlan::planned($stays, $shares, $lead, $this->feeIndex($stays, $shares, $lead));
    }

    /**
     * The lead stay, or the first live booking when the lead is cancelled: money above everything owed never goes to a
     * cancelled stay.
     *
     * @param  non-empty-list<array{booking: Reservation|Event, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
     */
    private function leadIndex(array $stays, Trip $trip): int
    {
        $live = array_filter($stays, fn (array $stay): bool => ! $this->isCancelled($stay['booking']));

        foreach ($live as $index => $stay) {
            if ($stay['booking'] instanceof Reservation && $stay['booking']->id === $trip->lead_reservation_id) {
                return $index;
            }
        }

        return array_key_first($live) ?? 0;
    }

    private function isCancelled(Reservation|Event $booking): bool
    {
        return $booking instanceof Event ? $booking->status === EventStatus::Cancelled : $booking->status === ReservationStatus::Cancelled;
    }

    /**
     * The share that charges the Fixed surcharge: the lead's, or the largest one when the lead takes no share or its method
     * has no Fixed surcharge. Null when no lodge's method has one.
     *
     * @param  non-empty-list<array{booking: Reservation|Event, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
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
