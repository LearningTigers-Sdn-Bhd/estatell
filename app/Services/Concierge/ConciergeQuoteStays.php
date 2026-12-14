<?php

namespace App\Services\Concierge;

use App\Enums\UnitStatus;
use App\Models\ConciergeQuote;
use App\Models\ReservationUnit;
use App\Services\FrontDesk\SelfCheckInPayment;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Whether a stay was booked from an AI quote link, and what its Payment step asks. Such a stay pays the whole stay up front,
 * for every room of the quote, on the first room's page, so its Payment step asks for the whole bill of each room and is
 * worded as a booking. Reads only. See docs/35-ai-assistant/03-places-and-routes.md#room-sets.
 */
class ConciergeQuoteStays
{
    public function __construct(private SelfCheckInPayment $payment) {}

    public function isQuoted(ReservationUnit $stay): bool
    {
        return ConciergeQuote::query()->where('property_id', $stay->property_id)->where('reservation_id', $stay->reservation_id)->exists();
    }

    /**
     * The rooms one payment of the stay pays for: every Confirmed room of a quoted reservation, in order, or the stay alone.
     *
     * @return Collection<int, ReservationUnit>
     */
    public function rooms(ReservationUnit $stay): Collection
    {
        if (! $this->isQuoted($stay)) {
            return new Collection([$stay]);
        }

        $rooms = ReservationUnit::query()->where('property_id', $stay->property_id)->where('reservation_id', $stay->reservation_id)
            ->where('status', UnitStatus::Confirmed)->orderBy('id')->get();

        return $rooms->contains('id', $stay->id) ? $rooms : new Collection([$stay]);
    }

    /**
     * What the Payment step asks before check-in, as a decimal string with two places: Collect now for a walk-in or a
     * booking, and the whole bill and deposit of every room for a quote (`SelfCheckInPayment::shortfall` with the whole stay).
     */
    public function shortfall(ReservationUnit $stay): string
    {
        $wholeStay = $this->isQuoted($stay);

        if (! $wholeStay) {
            return $this->payment->shortfall($stay);
        }

        $total = $this->rooms($stay)->reduce(fn (BigDecimal $sum, ReservationUnit $room): BigDecimal => $sum->plus($this->payment->shortfall($room, wholeStay: true)), BigDecimal::zero());

        return (string) $total->toScale(2);
    }
}
