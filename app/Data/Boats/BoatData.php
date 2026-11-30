<?php

namespace App\Data\Boats;

use App\Models\TransportVehicle;
use Spatie\LaravelData\Data;

/** One boat on the Boat list tab and in the manifest's boat select. */
class BoatData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $registration,
        public ?int $seats,
        public bool $active,
    ) {}

    public static function fromModel(TransportVehicle $boat): self
    {
        return new self($boat->id, $boat->name, $boat->registration, $boat->seats, $boat->active);
    }
}
