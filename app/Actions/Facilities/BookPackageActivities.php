<?php

namespace App\Actions\Facilities;

use App\Data\Facilities\FacilityBookingInputData;
use App\Data\Reservations\PackageActivityPickData;
use App\Enums\StayType;
use App\Features\Facilities;
use App\Models\Facility;
use App\Models\RatePlanActivity;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Throwable;

class BookPackageActivities
{
    public function __construct(private BookFacility $bookFacility) {}

    /**
     * Book the ticked package activities of a new booking, each In package (no price, nothing posted), through
     * `BookFacility`, which checks the session and the places left. Each pick must be an activity that a package plan
     * of an overnight unit suggests, on a date from that unit's arrival to its departure; it is charged to that unit.
     * Refuses `activity_not_in_package` with the Facilities feature off or for any other pick. A refused pick rolls back
     * the picks booked before it, so nothing is written.
     * Returns null when every pick is booked, or the index of the refused pick with `BookFacility`'s result.
     * See docs/09-packages/03-package-activities.md#booking-form.
     *
     * @param  list<PackageActivityPickData>  $picks
     * @return array{index: int, result: FacilityBookingResult}|null
     */
    public function __invoke(User $actor, Reservation $reservation, array $picks): ?array
    {
        if ($picks === []) {
            return null;
        }

        DB::beginTransaction();

        try {
            $refused = $this->bookAll($actor, $reservation, $picks);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $refused === null ? DB::commit() : DB::rollBack();

        return $refused;
    }

    /**
     * @param  list<PackageActivityPickData>  $picks
     * @return array{index: int, result: FacilityBookingResult}|null
     */
    private function bookAll(User $actor, Reservation $reservation, array $picks): ?array
    {
        $enabled = Feature::for($reservation->property)->active(Facilities::class);
        $units = $reservation->units()->where('stay_type', StayType::Overnight->value)->orderBy('id')->get();
        $suggested = RatePlanActivity::query()
            ->where('property_id', $reservation->property_id)
            ->whereIn('rate_plan_id', $units->pluck('rate_plan_id'))
            ->get(['rate_plan_id', 'facility_id']);

        foreach ($picks as $index => $pick) {
            $unit = $enabled ? $units->first(fn (ReservationUnit $unit): bool => $suggested->contains(fn (RatePlanActivity $activity): bool => $activity->rate_plan_id === $unit->rate_plan_id && $activity->facility_id === $pick->facilityId)
                && $pick->bookingDate >= $unit->arrival_date->toDateString()
                && $pick->bookingDate <= $unit->departure_date->toDateString()) : null;

            if ($unit === null) {
                return ['index' => $index, 'result' => FacilityBookingResult::refused(FacilityBookingResult::REFUSAL_NOT_IN_PACKAGE, Facility::query()->where('property_id', $reservation->property_id)->whereKey($pick->facilityId)->value('name'))];
            }

            $result = $this->bookFacility->forReservation($actor, $reservation, new FacilityBookingInputData(
                facilityId: $pick->facilityId,
                bookingDate: $pick->bookingDate,
                startsAt: $pick->startsAt,
                endsAt: $pick->endsAt,
                quantity: $pick->quantity,
                unitAmount: null,
                notes: null,
                chargeTo: 'u'.$unit->id,
                includedInPackage: true,
            ));

            if ($result->isRefused()) {
                return ['index' => $index, 'result' => $result];
            }
        }

        return null;
    }
}
