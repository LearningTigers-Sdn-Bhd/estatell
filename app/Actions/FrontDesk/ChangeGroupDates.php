<?php

namespace App\Actions\FrontDesk;

use App\Actions\Facilities\FacilityBookingsMoved;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Reservations\ReservationRoomBox;
use Brick\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

class ChangeGroupDates
{
    public function __construct(
        private ChangeUnitDates $changeUnitDates,
        private ReservationRoomBox $roomBox,
    ) {}

    /**
     * Give the picked units of a reservation the same arrival and departure, all or nothing. With `$arrival` null each
     * unit keeps its own arrival and only the departure changes, which is how CheckedIn units change together. The units
     * and then their room types are locked in id order, `ChangeUnitDates` runs once per unit, and the first refusal rolls
     * every unit back and names its unit. A CheckedIn unit can only stay longer here (`shorter_in_house`): leaving
     * earlier can have a fee per unit, so it changes alone. A unit already on the dates is skipped, and when every
     * unit is, the change is refused (`dates_unchanged`). A unit id that is not a unit of the reservation is ignored,
     * and no unit left is refused (`no_units_selected`).
     *
     * `$restrictionOverrideReason` applies to every unit, and the route passes it only to a user with
     * `rates.override-restrictions`. Each unit keeps its own `reservation.unit_dates_changed` entry. Permissions are
     * checked by the route. See docs/18-front-desk/01-check-in-and-check-out.md#change-the-dates-of-a-group.
     *
     * @param  list<int>  $unitIds
     */
    public function __invoke(User $actor, Reservation $reservation, array $unitIds, ?CarbonInterface $arrival, CarbonInterface $departure, ?string $restrictionOverrideReason = null): ChangeGroupDatesResult
    {
        DB::beginTransaction();

        try {
            $units = $reservation->units()->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get();

            if ($units->isEmpty()) {
                DB::rollBack();

                return ChangeGroupDatesResult::refused(ChangeGroupDatesResult::REFUSAL_NO_UNITS);
            }

            RoomType::query()->whereIn('id', $units->pluck('room_type_id')->unique())->orderBy('id')->lockForUpdate()->get();

            $changed = 0;
            $unassignedUnits = 0;
            $previousTotal = null;
            $newTotal = null;
            $facilityBookings = FacilityBookingsMoved::none();

            foreach ($units as $unit) {
                /** @var ReservationUnit $unit */
                $result = $unit->status === UnitStatus::CheckedIn && $departure->toDateString() < $unit->departure_date->toDateString()
                    ? StayDatesResult::refused(ChangeGroupDatesResult::REFUSAL_SHORTER_IN_HOUSE)
                    : ($this->changeUnitDates)($actor, $unit, $arrival ?? $unit->arrival_date, $departure, restrictionOverrideReason: $restrictionOverrideReason);

                if ($result->refusal === UnitStayResult::REFUSAL_DATES_UNCHANGED) {
                    continue;
                }

                if ($result->isRefused()) {
                    DB::rollBack();

                    return ChangeGroupDatesResult::refused((string) $result->refusal, $unit->id, $this->label($unit));
                }

                $changed++;
                $unassignedUnits += $result->unassignedNights > 0 ? 1 : 0;
                $previousTotal = $this->add($previousTotal, $result->previousTotal);
                $newTotal = $this->add($newTotal, $result->newTotal);
                $facilityBookings = $facilityBookings->plus($result->facilityBookings);
            }

            if ($previousTotal === null || $newTotal === null) {
                DB::rollBack();

                return ChangeGroupDatesResult::refused(UnitStayResult::REFUSAL_DATES_UNCHANGED);
            }

            DB::commit();

            return ChangeGroupDatesResult::done($changed, $unassignedUnits, $previousTotal, $newTotal, $facilityBookings);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    private function add(?Money $sum, ?Money $amount): ?Money
    {
        return $sum === null || $amount === null ? ($sum ?? $amount) : $sum->plus($amount);
    }

    private function label(ReservationUnit $unit): string
    {
        $assigned = $this->roomBox->assignmentsForUnits([$unit->id])[$unit->id] ?? __('Not assigned');

        return $unit->roomType->name.' · '.$assigned;
    }
}
