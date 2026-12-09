<?php

namespace App\Data\Transfers;

use App\Actions\Transportation\AddPickedNames;
use Spatie\LaravelData\Data;

/**
 * What staff set in Put on a van: the vehicle, the driver and the guide (null for Not set), and a pick-up time (`H:i`)
 * when one is given. A van or person typed into a picker comes as a name (`vehicleName`, `driverName`, `guideName`) in
 * place of an id, with an optional plate and seats for a new van and phone for a new driver or guide.
 * `AssignTransferRun` turns the names into ids first. See docs/24-transportation/09-transfers-page.md#put-on-a-van.
 */
class VanRunData extends Data
{
    public function __construct(
        public ?int $vehicleId = null,
        public ?int $driverId = null,
        public ?int $guideId = null,
        public ?string $pickupTime = null,
        public ?string $vehicleName = null,
        public ?string $driverName = null,
        public ?string $guideName = null,
        public ?string $vehicleRegistration = null,
        public ?int $vehicleSeats = null,
        public ?string $driverPhone = null,
        public ?string $guidePhone = null,
    ) {}

    /** Whether staff typed a van or a person that must be found or added first. */
    public function hasNames(): bool
    {
        return $this->vehicleName !== null || $this->driverName !== null || $this->guideName !== null;
    }

    /**
     * The typed crew names, the driver first.
     *
     * @return list<string>
     */
    public function crewNames(): array
    {
        return array_values(array_filter([$this->driverName, $this->guideName], fn (?string $name): bool => $name !== null));
    }

    /**
     * The phones typed for a new driver or guide, keyed for `AddPickedNames`.
     *
     * @return array<string, string>
     */
    public function crewPhones(): array
    {
        return array_filter([
            AddPickedNames::key($this->driverName) => $this->driverName === null ? null : $this->driverPhone,
            AddPickedNames::key($this->guideName) => $this->guideName === null ? null : $this->guidePhone,
        ], fn (?string $phone): bool => $phone !== null);
    }

    /**
     * A copy with the typed names replaced by the ids `AddPickedNames` returned.
     *
     * @param  array{vehicleId: ?int, crewIds: array<string, int>}  $picked
     */
    public function withPickedIds(array $picked): self
    {
        return new self(
            vehicleId: $this->vehicleName === null ? $this->vehicleId : $picked['vehicleId'],
            driverId: $this->driverName === null ? $this->driverId : $picked['crewIds'][AddPickedNames::key($this->driverName)],
            guideId: $this->guideName === null ? $this->guideId : $picked['crewIds'][AddPickedNames::key($this->guideName)],
            pickupTime: $this->pickupTime,
        );
    }
}
