<?php

namespace App\Actions\Concierge;

use App\Actions\Kiosk\BookWalkIn;
use App\Actions\Kiosk\KioskWalkInResult;
use App\Data\Kiosk\KioskWalkInData;
use App\Data\Kiosk\KioskWalkInRoomData;
use App\Models\Guest;
use App\Models\KioskWalkInHold;
use App\Models\Property;
use App\Models\ReservationUnit;

class BookConciergeWalkIn
{
    /** Unpaid walk-ins a property may have open at once, so nobody can lock every room from the lobby page. The rooms of one reservation count once. */
    public const int MAX_OPEN_HOLDS = 10;

    public function __construct(private BookWalkIn $bookWalkIn) {}

    /**
     * Book the rooms for a guest who has no booking, with the kiosk's walk-in rules: the server prices it, the booking is
     * held for `BookWalkIn::HOLD_MINUTES`, and a hold nobody pays is released by `ReleaseExpiredKioskHold`. The room is
     * the guest's only after the payment step. Refused, writing nothing, with `walk_in_disabled` while the property
     * has the switch off, `busy` while `MAX_OPEN_HOLDS` holds are open, or `no_room_available`. A quote link passes its
     * `$ratePlanId` and `$quoted`: the RoomQuotes scope is its switch, so the walk-in switch is not checked, but the hold
     * limit is shared. See docs/35-ai-assistant/03-places-and-routes.md#quote-links.
     *
     * @param  non-empty-list<KioskWalkInRoomData>  $rooms
     */
    public function __invoke(Property $property, KioskWalkInData $search, array $rooms, ?Guest $guest = null, ?int $ratePlanId = null, bool $quoted = false): KioskWalkInResult
    {
        $property->loadMissing('settings');

        if (! $quoted && ! $property->settings->concierge_walk_in_enabled) {
            return new KioskWalkInResult(refusal: 'walk_in_disabled');
        }

        $open = ReservationUnit::query()->where('property_id', $property->id)
            ->whereIn('id', KioskWalkInHold::query()->select('reservation_unit_id')->where('property_id', $property->id)->whereNull('released_at')->where('expires_at', '>', now()))
            ->distinct()->count('reservation_id');

        if ($open >= self::MAX_OPEN_HOLDS) {
            return new KioskWalkInResult(refusal: 'busy');
        }

        return $this->bookWalkIn->book($property, null, $search, $rooms, $guest, $ratePlanId);
    }
}
