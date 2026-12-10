<?php

namespace App\Actions\Transportation;

use App\Data\Reservations\ReservationUnitOptionData;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransportDeparture;
use App\Models\UnitTransportLeg;
use App\Models\User;
use App\Services\Reservations\ReservationRoomBox;
use Illuminate\Database\Eloquent\Collection;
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
     * `$changes` is keyed by unit id, then by mode and direction (`boat.in`), or with the part of a transfer in parts
     * (`road.in.2`; no part is part 1): a `TransportLegData` sets the leg, null clears it ("Not set"), and a missing key
     * leaves it as it is.
     *
     * Lock order: every distinct departure first (shared, by id), then the units (by id), as `SetTransportLeg`. Each unit
     * then runs its legs in travel order. Within one mode and direction it clears from the last part down, then sets from
     * the first part up, so the keys describe the parts as they end up: clearing part 2 of 2 and setting part 1 with
     * part 2's values removes the first part. The first refusal rolls back everything, so no unit is saved and nothing
     * is logged. Replaced `SetTransportLegs` in step 11.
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

                $laterParts = $this->laterParts($units);
                $postedChargeKept = false;

                foreach ($units as $unit) {
                    foreach (self::travelOrder() as [$mode, $direction]) {
                        $parts = self::partsOf($changes[$unit->id], $mode->value.'.'.$direction->value);

                        $clears = array_filter(
                            array_keys(array_filter($parts, fn (?TransportLegData $leg): bool => $leg === null)),
                            fn (int $part): bool => $part === 1 || in_array($part, $laterParts[$unit->id.'.'.$mode->value.'.'.$direction->value] ?? [], true),
                        );

                        foreach (array_reverse($clears) as $part) {
                            $result = ($this->clearLeg)($actor, $unit, $mode, $direction, $part);

                            if ($result->isRefused()) {
                                throw new UnitLegRefused($result, $unit);
                            }

                            $postedChargeKept = $postedChargeKept || $result->postedChargeKept;
                        }

                        foreach (array_filter($parts) as $part => $leg) {
                            $leg = clone $leg;
                            $leg->part = $part;
                            $result = ($this->setLeg)($actor, $unit, $leg);

                            if ($result->isRefused()) {
                                throw new UnitLegRefused($result, $unit);
                            }

                            $postedChargeKept = $postedChargeKept || $result->postedChargeKept;
                        }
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

    /**
     * The changes of one mode and direction, keyed by part and sorted: `road.in` is part 1, `road.in.2` part 2.
     *
     * @param  array<string, TransportLegData|null>  $changes
     * @return array<int, TransportLegData|null>
     */
    private static function partsOf(array $changes, string $prefix): array
    {
        $parts = [];

        foreach ($changes as $key => $leg) {
            if ($key === $prefix) {
                $parts[1] = $leg;
            } elseif (preg_match('/^'.preg_quote($prefix, '/').'\.(\d+)$/', $key, $match) === 1) {
                $parts[(int) $match[1]] = $leg;
            }
        }

        ksort($parts);

        return $parts;
    }

    /**
     * The parts after the first that each unit already has, keyed `{unit id}.{mode}.{direction}`, read once so "No
     * transfer" does not clear parts 2 to 5 of every room one by one when most rooms have one part. Part 1 is always
     * cleared, so a mode that is off or a closed unit still refuses.
     *
     * @param  Collection<int, ReservationUnit>  $units
     * @return array<string, list<int>>
     */
    private function laterParts(Collection $units): array
    {
        $parts = [];
        $legs = UnitTransportLeg::query()
            ->whereIn('reservation_unit_id', $units->modelKeys())
            ->where('part', '>', 1)
            ->get(['reservation_unit_id', 'mode', 'direction', 'part']);

        foreach ($legs as $leg) {
            $parts[$leg->reservation_unit_id.'.'.$leg->mode->value.'.'.$leg->direction->value][] = $leg->part;
        }

        return $parts;
    }

    /** "Double · 104", the label of the unit on the reservation page. Read only when a refusal names it. */
    private function label(ReservationUnit $unit): string
    {
        $unit->loadMissing('roomType');
        $assigned = $this->roomBox->assignmentsForUnits([$unit->id])[$unit->id] ?? null;

        return ReservationUnitOptionData::fromModel($unit, $assigned)->label;
    }
}
