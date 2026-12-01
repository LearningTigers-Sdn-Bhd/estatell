<?php

namespace App\Actions\Transportation;

use App\Data\Reservations\ReservationUnitOptionData;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransportDeparture;
use App\Models\User;
use App\Services\Reservations\ReservationRoomBox;
use Illuminate\Support\Facades\DB;

class SetTransportLegs
{
    public function __construct(
        private SetTransportLeg $setLeg,
        private ClearTransportLeg $clearLeg,
        private ReservationRoomBox $roomBox,
    ) {}

    /**
     * Set or clear the legs of several units of one reservation, as one change (Set transport, the portal's boats).
     * `$changes` is keyed by unit id, then by mode and direction (`boat.in`): a `TransportLegData` sets the leg, null
     * clears it ("Not set"), and a missing key leaves it as it is.
     *
     * Lock order: every distinct departure first (shared, by id), then the units (by id), as `SetTransportLeg`. Each unit
     * then runs its legs in travel order. The first refusal rolls back everything, so no unit is saved and nothing is
     * logged. Replaced `SetTransportLegs` in step 11.
     *
     * @param  array<int, array<string, TransportLegData|null>>  $changes
     */
    public function __invoke(User $actor, Reservation $reservation, array $changes): TransportLegsResult
    {
        $unitIds = array_keys($changes);
        sort($unitIds);
        $departureIds = collect($changes)
            ->flatten()
            ->filter(fn (?TransportLegData $leg): bool => $leg?->departureId !== null)
            ->map(fn (TransportLegData $leg): int => (int) $leg->departureId)
            ->unique()
            ->sort()
            ->values()
            ->all();

        try {
            return DB::transaction(function () use ($actor, $reservation, $changes, $unitIds, $departureIds): TransportLegsResult {
                if ($departureIds !== []) {
                    TransportDeparture::query()->whereKey($departureIds)->orderBy('id')->sharedLock()->get();
                }

                $units = ReservationUnit::query()
                    ->where('reservation_id', $reservation->id)
                    ->whereKey($unitIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $postedChargeKept = false;

                foreach ($units as $unit) {
                    foreach (self::travelOrder() as [$mode, $direction]) {
                        $key = $mode->value.'.'.$direction->value;

                        if (! array_key_exists($key, $changes[$unit->id])) {
                            continue;
                        }

                        $leg = $changes[$unit->id][$key];
                        $result = $leg === null
                            ? ($this->clearLeg)($actor, $unit, $mode, $direction)
                            : ($this->setLeg)($actor, $unit, $leg);

                        if ($result->isRefused()) {
                            throw new UnitLegRefused($result, $unit);
                        }

                        $postedChargeKept = $postedChargeKept || $result->postedChargeKept;
                    }
                }

                return TransportLegsResult::done($postedChargeKept);
            });
        } catch (UnitLegRefused $refused) {
            return TransportLegsResult::refused((string) $refused->result->refusal, $refused->unit->id, $this->label($refused->unit), $refused->result->detail);
        }
    }

    /**
     * The legs in the order a guest travels: in by road then boat (airport, jetty, island), out by boat then road.
     *
     * @return list<array{TransportMode, TransportDirection}>
     */
    public static function travelOrder(): array
    {
        return [
            [TransportMode::Road, TransportDirection::In],
            [TransportMode::Boat, TransportDirection::In],
            [TransportMode::Boat, TransportDirection::Out],
            [TransportMode::Road, TransportDirection::Out],
        ];
    }

    /** "Double · 104", the label of the unit on the reservation page. Read only when a refusal names it. */
    private function label(ReservationUnit $unit): string
    {
        $unit->loadMissing('roomType');
        $assigned = $this->roomBox->assignmentsForUnits([$unit->id])[$unit->id] ?? null;

        return ReservationUnitOptionData::fromModel($unit, $assigned)->label;
    }
}
