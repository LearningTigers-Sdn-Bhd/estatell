<?php

namespace App\Data\Boats;

use App\Actions\Transportation\AddPickedNames;
use App\Enums\TransportDirection;
use Spatie\LaravelData\Data;

/**
 * What staff set on a sailing: the boat, one person in charge and the assistants. Times (`H:i`) are only changed when
 * `setsTimes` is true; then both are given, or both are null to go back to the timetable. `SaveSailing` and
 * `AddSailingBoat` check them. `direction` and `pickupPoint` are for an extra trip (`AddExtraSailing`), which has no departure.
 * A boat or person typed into a picker comes as a name (`boatName`, `inChargeName`, `assistantNames`) in place of an id,
 * with an optional registration and seats for a new boat (`boatRegistration`, `boatSeats`) and phone for a new
 * person in charge (`inChargePhone`). `SaveWithPickedNames` turns the names into ids before the save.
 */
class SailingData extends Data
{
    /**
     * @param  list<int>  $assistantIds
     * @param  list<string>  $assistantNames
     */
    public function __construct(
        public ?int $boatId = null,
        public ?int $inChargeId = null,
        public array $assistantIds = [],
        public bool $setsTimes = false,
        public ?string $leavesAt = null,
        public ?string $arrivesAt = null,
        public ?TransportDirection $direction = null,
        public ?string $pickupPoint = null,
        public ?string $boatName = null,
        public ?string $inChargeName = null,
        public array $assistantNames = [],
        public ?string $inChargePhone = null,
        public ?string $boatRegistration = null,
        public ?int $boatSeats = null,
    ) {}

    /**
     * The phone typed for a new person in charge, keyed for `AddPickedNames`.
     *
     * @return array<string, string>
     */
    public function crewPhones(): array
    {
        return $this->inChargeName === null || $this->inChargePhone === null ? [] : [AddPickedNames::key($this->inChargeName) => $this->inChargePhone];
    }

    /** Whether staff typed a boat or a person that must be found or added first. */
    public function hasNames(): bool
    {
        return $this->boatName !== null || $this->inChargeName !== null || $this->assistantNames !== [];
    }

    /**
     * The typed crew names, the person in charge first.
     *
     * @return list<string>
     */
    public function crewNames(): array
    {
        return array_values(array_filter([$this->inChargeName, ...$this->assistantNames], fn (?string $name): bool => $name !== null));
    }

    /**
     * A copy with the typed names replaced by the ids `AddPickedNames` returned.
     *
     * @param  array{vehicleId: ?int, crewIds: array<string, int>}  $picked
     */
    public function withPickedIds(array $picked): self
    {
        return new self(
            boatId: $this->boatName === null ? $this->boatId : $picked['vehicleId'],
            inChargeId: $this->inChargeName === null ? $this->inChargeId : $picked['crewIds'][AddPickedNames::key($this->inChargeName)],
            assistantIds: [
                ...$this->assistantIds,
                ...array_map(fn (string $name): int => $picked['crewIds'][AddPickedNames::key($name)], $this->assistantNames),
            ],
            setsTimes: $this->setsTimes,
            leavesAt: $this->leavesAt,
            arrivesAt: $this->arrivesAt,
            direction: $this->direction,
            pickupPoint: $this->pickupPoint,
        );
    }

    /**
     * The assistants without duplicates and without the person in charge.
     *
     * @return list<int>
     */
    public function assistants(): array
    {
        return array_values(collect($this->assistantIds)
            ->map(intval(...))
            ->reject(fn (int $id): bool => $id === $this->inChargeId)
            ->unique()
            ->sort()
            ->all());
    }
}
