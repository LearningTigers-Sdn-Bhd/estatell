<?php

namespace App\Actions\Facilities;

use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\User;
use App\Services\Facilities\FacilityUpcomingBookings;
use Illuminate\Support\Facades\DB;

class ChangeFacilityKind
{
    public const string REFUSAL_HAS_LIVE_BOOKINGS = 'has_live_bookings';

    public function __construct(private FacilityUpcomingBookings $upcomingBookings) {}

    /**
     * Move a facility between Settings › Activities and Settings › Facilities. It goes to the end of its new list.
     * Its sessions and guide and boat assignments stay. Logs `facility.kind_changed`.
     * See docs/33-facilities/07-activities.md#move-between-pages.
     *
     * Returns false, and saves nothing, when it already has that kind, or when it has a Tentative or Confirmed booking
     * from the business date on (`has_live_bookings`).
     */
    public function __invoke(User $actor, Facility $facility, FacilityKind $kind): bool
    {
        return DB::transaction(function () use ($actor, $facility, $kind): bool {
            $facility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $from = $facility->kind;

            if ($from === $kind || $this->upcomingBookings->exist($facility)) {
                return false;
            }

            $facility->kind = $kind;
            $facility->position = ((int) Facility::query()->where('property_id', $facility->property_id)->max('position')) + 1;
            $facility->save();

            activity()
                ->performedOn($facility)
                ->causedBy($actor)
                ->event('facility.kind_changed')
                ->withProperties(['property_id' => $facility->property_id, 'from' => $from->value, 'to' => $kind->value])
                ->log('Facility kind changed');

            return true;
        });
    }
}
