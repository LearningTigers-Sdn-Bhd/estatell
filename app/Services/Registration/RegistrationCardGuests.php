<?php

namespace App\Services\Registration;

use App\Data\Registration\RegistrationCardGuestData;
use App\Data\Reservations\ReservationUnitOptionData;
use App\Enums\RegistrationCardStatus;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitGuest;
use App\Services\Reservations\ReservationRoomBox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The guests of a reservation who can have a registration card, for the Guest menu of the staff card sheet.
 * Same rule as `RegistrationCardRequirement::canHaveCard()`, read in one query. It writes nothing.
 */
class RegistrationCardGuests
{
    public function __construct(private ReservationRoomBox $roomBox) {}

    /**
     * @return list<RegistrationCardGuestData> in the order of the Guests tab
     */
    public function for(Reservation $reservation): array
    {
        $guests = UnitGuest::query()
            ->whereHas('reservationUnit', fn (Builder $unit): Builder => $unit
                ->where('reservation_id', $reservation->id)
                ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn]))
            ->whereHas('guest', fn (Builder $guest): Builder => $guest->whereNull('merged_into_id')->whereNull('anonymized_at'))
            ->with([
                'guest:id,full_name',
                'reservationUnit.roomType',
                'registrationCards' => fn ($cards) => $cards->where('status', '<>', RegistrationCardStatus::Void->value),
            ])
            ->orderBy('reservation_unit_id')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        $assigned = $this->roomBox->assignmentsForUnits(array_values(array_map(intval(...), $guests->pluck('reservation_unit_id')->unique()->all())));

        $units = $guests->pluck('reservationUnit')->unique('id')->keyBy('id')
            ->map(fn (ReservationUnit $unit): ReservationUnitOptionData => ReservationUnitOptionData::fromModel($unit, $assigned[$unit->id] ?? null));
        $places = $this->places($units);
        $stays = $guests->countBy('guest_id');

        return array_values($guests->map(function (UnitGuest $unitGuest) use ($units, $places, $stays): RegistrationCardGuestData {
            $unit = $units[$unitGuest->reservation_unit_id];
            $place = $places[$unit->id];

            return RegistrationCardGuestData::fromModel(
                $unitGuest,
                $unit->label.$place,
                $stays[$unitGuest->guest_id] > 1 ? ($unit->assigned ?? $unit->label).$place : null,
            );
        })->all());
    }

    /**
     * " · Unit 1" for units that share a label, for example two unassigned rooms of one type. Empty for the others.
     *
     * @param  Collection<int, ReservationUnitOptionData>  $units  By unit id
     * @return array<int, string>
     */
    private function places(Collection $units): array
    {
        $places = [];

        foreach ($units->groupBy('label') as $sameLabel) {
            foreach ($sameLabel->values() as $index => $unit) {
                $places[$unit->id] = $sameLabel->count() > 1 ? ' · '.__('Unit :number', ['number' => $index + 1]) : '';
            }
        }

        return $places;
    }
}
