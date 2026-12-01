<?php

namespace App\Data\Transfers;

use App\Models\TransportCrewMember;
use Spatie\LaravelData\Data;

/**
 * One driver on the Drivers tab and in the run sheet's driver select. `label` adds the subcontractor in brackets:
 * "Ah Seng (Kinabatangan Tours)".
 */
class TransferDriverData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $label,
        public ?string $phone,
        public ?string $subcontractor,
        public bool $active,
    ) {}

    public static function fromModel(TransportCrewMember $driver): self
    {
        return new self(
            id: $driver->id,
            name: $driver->name,
            label: $driver->works_for === null ? $driver->name : "{$driver->name} ({$driver->works_for})",
            phone: $driver->phone,
            subcontractor: $driver->works_for,
            active: $driver->active,
        );
    }
}
