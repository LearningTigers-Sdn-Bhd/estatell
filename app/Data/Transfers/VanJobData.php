<?php

namespace App\Data\Transfers;

use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use Spatie\LaravelData\Data;

/**
 * One van job on the Transfers page: a van and driver going out without guests. `leavesAt` is `HH:MM`. The ids fill the
 * Edit Dialog; the names show in the row and on the Vans board. `done` is the Done tick.
 * See docs/24-transportation/09-transfers-page.md#van-jobs.
 */
class VanJobData extends Data
{
    public function __construct(
        public int $id,
        public string $leavesAt,
        public string $jobType,
        public string $jobLabel,
        public ?int $vehicleId,
        public ?string $vehicle,
        public ?int $driverId,
        public ?string $driver,
        public ?string $note,
        public bool $done,
        public string $date,
    ) {}

    public static function fromModel(TransportRun $job): self
    {
        $driver = $job->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);

        return new self(
            id: $job->id,
            leavesAt: substr((string) $job->leaves_at, 0, 5),
            jobType: $job->job_type->value,
            jobLabel: $job->job_type->label(),
            vehicleId: $job->vehicle_id,
            vehicle: $job->vehicle?->name,
            driverId: $driver?->id,
            driver: $driver?->name,
            note: $job->note,
            done: $job->done_at !== null,
            date: $job->date->toDateString(),
        );
    }
}
