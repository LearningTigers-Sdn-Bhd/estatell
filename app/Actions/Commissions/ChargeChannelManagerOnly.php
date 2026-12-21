<?php

namespace App\Actions\Commissions;

use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\CommissionEntryType;
use App\Enums\CommissionService;
use App\Enums\PropertyProduct;
use App\Enums\PropertyStatus;
use App\Enums\UnitStatus;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelManagerPrice;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Services\Channels\ChannexReservations;
use App\Services\Commissions\ChannelManagerPrices;
use App\Services\Commissions\PropertyCommissionPeriods;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Charges each Channel Manager only property for one month, on the 1st of the next. Two kinds of entries, both owed
 * to estatell and both only inside the property's Channel manager charging periods:
 *
 * - **Plan fee** (`plan_fee`): the monthly fee and each room above the ones it covers, cut to the days of the month in a
 *   charging period. Rooms are counted on the run.
 * - **Booking share** (`commission`): the price's percent of each OTA booking that checked out in the month, on the
 *   amount the OTA sent. A booking with every room cancelled, or in another currency, is not charged.
 *
 * The price is the one in force on the month's first day. Every entry has an idempotency key, so a second run of the same
 * month writes nothing. Returns how many entries were written. See docs/30-commission-fees/07-channel-manager-only-price.md.
 */
class ChargeChannelManagerOnly
{
    public function __construct(
        private ChannelManagerPrices $prices,
        private PropertyCommissionPeriods $periods,
        private ChannexReservations $channexReservations,
        private PostCommissionEntry $postCommissionEntry,
    ) {}

    public function __invoke(CarbonImmutable $month, CarbonImmutable $dueDate, ?Property $only = null): int
    {
        $first = $month->startOfMonth()->startOfDay();

        return Property::query()
            ->where('product', PropertyProduct::ChannelManagerOnly)
            ->where('status', PropertyStatus::Live)
            ->when($only !== null, fn ($query) => $query->whereKey($only->id))
            ->with('settings')
            ->get()
            ->sum(fn (Property $property): int => $this->charge($property, $first, $dueDate));
    }

    private function charge(Property $property, CarbonImmutable $first, CarbonImmutable $dueDate): int
    {
        $price = $this->prices->on($property, $first);

        if ($price === null) {
            return 0;
        }

        $covered = $this->periods->coveredDays($property->id, CommissionService::ChannelManager, $first, $first->endOfMonth()->startOfDay());

        if ($covered === []) {
            return 0;
        }

        return DB::transaction(fn (): int => $this->planFee($property, $price, $first, $dueDate, count($covered)) + $this->bookingShares($property, $price, $first, $dueDate, $covered));
    }

    private function planFee(Property $property, ChannelManagerPrice $price, CarbonImmutable $first, CarbonImmutable $dueDate, int $days): int
    {
        $rooms = Room::query()->where('property_id', $property->id)->active()->count();
        $fee = $this->prices->monthlyFee($price, $rooms, $days, $first->daysInMonth);

        if (BigDecimal::of($fee)->isZero()) {
            return 0;
        }

        $currency = $property->settings->currency->getCurrencyCode();
        $parts = [__('monthly fee :currency :amount', ['currency' => $currency, 'amount' => $price->monthly_fee])];
        $extra = $this->prices->extraRooms($price, $rooms);

        if ($extra > 0) {
            $parts[] = __(':count rooms above :included × :currency :amount', ['count' => $extra, 'included' => $price->included_rooms, 'currency' => $currency, 'amount' => $price->extra_room_fee]);
        }

        if ($days < $first->daysInMonth) {
            $parts[] = __(':days of :total days', ['days' => $days, 'total' => $first->daysInMonth]);
        }

        $entry = ($this->postCommissionEntry)($property, new CommissionEntryInputData(
            type: CommissionEntryType::PlanFee,
            amount: (string) BigDecimal::of($fee)->negated(),
            dueDate: $dueDate,
            service: CommissionService::ChannelManager,
            idempotencyKey: "plan-fee:{$property->id}:{$first->format('Y-m')}",
            reason: __('Channel Manager only, :month: :parts', ['month' => $first->format('F Y'), 'parts' => implode(', ', $parts)]),
        ));

        return (int) $entry->wasRecentlyCreated;
    }

    /**
     * @param  array<string, true>  $covered  The days of the month the property is charged for.
     */
    private function bookingShares(Property $property, ChannelManagerPrice $price, CarbonImmutable $first, CarbonImmutable $dueDate, array $covered): int
    {
        if (BigDecimal::of($price->booking_percent)->isZero()) {
            return 0;
        }

        $currency = $property->settings->currency->getCurrencyCode();
        $posted = 0;
        $reservations = $this->channexReservations->constrain(Reservation::query())
            ->where('property_id', $property->id)
            ->whereHas('units')
            ->with('units')
            ->whereRaw('(select max(departure_date) from reservation_units where reservation_units.reservation_id = reservations.id) between ? and ?', [$first->toDateString(), $first->endOfMonth()->toDateString()])
            ->get();
        $payloads = $this->latestPayloads($reservations->modelKeys());

        foreach ($reservations as $reservation) {
            if ($reservation->units->every(fn (ReservationUnit $unit): bool => $unit->status === UnitStatus::Cancelled)
                || ! isset($covered[$this->periods->chargeDate($reservation)->toDateString()])) {
                continue;
            }

            $payload = $payloads[$reservation->id] ?? [];
            $amount = is_numeric($payload['amount'] ?? null) ? BigDecimal::of((string) $payload['amount']) : null;

            if ($amount === null || $amount->isZero() || ($payload['currency'] ?? $currency) !== $currency) {
                continue;
            }

            $share = $amount->multipliedBy($price->booking_percent)->dividedBy(100, 2, RoundingMode::HalfUp);

            if ($share->isZero()) {
                continue;
            }

            $entry = ($this->postCommissionEntry)($property, new CommissionEntryInputData(
                type: CommissionEntryType::Commission,
                amount: (string) $share->negated(),
                dueDate: $dueDate,
                reservationId: $reservation->id,
                service: CommissionService::ChannelManager,
                baseAmount: (string) $amount->toScale(2, RoundingMode::HalfUp),
                rate: $price->booking_percent,
                idempotencyKey: "cm-only-booking:{$reservation->id}",
            ));
            $posted += (int) $entry->wasRecentlyCreated;
        }

        return $posted;
    }

    /**
     * The newest message of each reservation's OTA booking, in one query.
     *
     * @param  array<int, int>  $reservationIds
     * @return array<int, array<string, mixed>>
     */
    private function latestPayloads(array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        $payloads = [];
        $revisions = ChannelBookingRevision::query()
            ->whereIn('id', ChannelBookingRevision::query()->selectRaw('max(id)')->whereIn('reservation_id', $reservationIds)->groupBy('reservation_id'))
            ->get(['reservation_id', 'payload']);

        foreach ($revisions as $revision) {
            $payloads[(int) $revision->reservation_id] = $revision->payload ?? [];
        }

        return $payloads;
    }
}
