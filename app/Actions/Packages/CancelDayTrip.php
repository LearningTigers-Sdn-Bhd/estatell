<?php

namespace App\Actions\Packages;

use App\Actions\Events\CancelEvent;
use App\Enums\PermissionEnum;
use App\Models\Event;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Packages\TripLodges;

class CancelDayTrip
{
    public const string REFUSAL_NOT_LINKED = 'day_trip_not_linked';

    public const string REFUSAL_ACCESS_DENIED = 'day_trip_access_denied';

    public const string REFUSAL_NOTHING_TO_CANCEL = 'nothing_to_cancel';

    public function __construct(private CancelEvent $cancelEvent, private TripLodges $tripLodges) {}

    /**
     * Cancel a day trip from a reservation of its trip, through `CancelEvent`: its tour is cancelled and a posted charge
     * on its Open folio is reversed. The folio stays Open for a refund or a fee.
     *
     * Returns the refusal code, or null when cancelled: `day_trip_not_linked` (not a day trip of this trip),
     * `day_trip_access_denied` (no `events.manage` at its lodge) or `nothing_to_cancel` (already Completed or
     * Cancelled). Logs `trip.day_trip_cancelled` on the reservation. See
     * docs/09-packages/04-cross-property-packages.md#day-trips.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation, int $eventId): ?string
    {
        $tripId = PackageStay::query()->where('reservation_id', $reservation->id)->value('package_group_id');
        $event = $tripId === null ? null : Event::query()->where('trip_id', $tripId)->with('property')->find($eventId);

        if ($event === null) {
            return self::REFUSAL_NOT_LINKED;
        }

        if (! $this->tripLodges->allows($actor, $property, $event->property, PermissionEnum::EventsManage)) {
            return self::REFUSAL_ACCESS_DENIED;
        }

        if (! ($this->cancelEvent)($actor, $event)) {
            return self::REFUSAL_NOTHING_TO_CANCEL;
        }

        activity()
            ->performedOn($reservation)
            ->causedBy($actor)
            ->event('trip.day_trip_cancelled')
            ->withProperties(['property_id' => $event->property_id, 'event_id' => $event->id])
            ->log('Day trip cancelled');

        return null;
    }
}
