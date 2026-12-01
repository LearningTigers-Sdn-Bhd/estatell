<?php

namespace App\Data\Transportation;

use App\Enums\TransportMode;
use App\Models\TransportVehicle;
use Spatie\LaravelData\Data;

/** One boat or road vehicle on Settings › Transportation › Vehicles. */
class TransportVehicleData extends Data
{
    public function __construct(
        public int $id,
        public TransportMode $mode,
        public string $modeLabel,
        public string $name,
        public ?string $registration,
        public ?int $seats,
        public bool $active,
    ) {}

    public static function fromModel(TransportVehicle $vehicle): self
    {
        return new self($vehicle->id, $vehicle->mode, $vehicle->mode->label(), $vehicle->name, $vehicle->registration, $vehicle->seats, $vehicle->active);
    }
}
