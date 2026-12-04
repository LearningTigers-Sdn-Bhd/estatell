<?php

namespace App\Actions\Transfers;

use App\Actions\Transportation\AddPickedNames;
use App\Enums\RunJobType;
use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SaveVanJob
{
    public function __construct(
        private AddPickedNames $addPickedNames,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    /**
     * Add a van job on a date, or change `$job`: the job type, the leave time (`H:i`), the van, the driver and the note.
     * A job carries no guests: no direction, no seats and no fare. A changed job keeps its date. A van or driver typed by
     * name (`$vehicleName`, `$driverName`) is found or added first, in the same transaction, a new one with
     * `$vehicleRegistration`, `$vehicleSeats` or `$driverPhone` when given. Refused for a date before the
     * business date (`date_closed`), a job that is gone (`job_not_found`), a done job (`job_done`) and a van or driver that
     * cannot be picked (`vehicle_not_found`, `driver_not_found`); a refusal adds no van or driver. The request requires
     * the note for Other. Logs `van_job.saved`. See docs/24-transportation/07-runs.md#jobs.
     */
    public function __invoke(
        User $actor,
        Property $property,
        CarbonImmutable $date,
        RunJobType $type,
        string $leavesAt,
        ?string $note,
        ?int $vehicleId,
        ?int $driverId,
        ?string $vehicleName = null,
        ?string $driverName = null,
        ?string $vehicleRegistration = null,
        ?string $driverPhone = null,
        ?TransportRun $job = null,
        ?int $vehicleSeats = null,
    ): VanJobResult {
        $date = $job->date ?? $date;

        if ($date->toDateString() < ($this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property))->toDateString()) {
            return VanJobResult::refused(VanJobResult::REFUSAL_DATE_CLOSED);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $date, $type, $leavesAt, $note, $vehicleId, $driverId, $vehicleName, $driverName, $vehicleRegistration, $driverPhone, $job, $vehicleSeats): VanJobResult {
                $locked = null;

                if ($job !== null) {
                    $locked = TransportRun::query()
                        ->ofMode(TransportMode::Road)
                        ->where('property_id', $property->id)
                        ->where('kind', RunKind::Job->value)
                        ->with('crew')
                        ->lockForUpdate()
                        ->find($job->id);

                    if ($locked === null) {
                        return VanJobResult::refused(VanJobResult::REFUSAL_JOB_NOT_FOUND);
                    }

                    if ($locked->done_at !== null) {
                        return VanJobResult::refused(VanJobResult::REFUSAL_JOB_DONE);
                    }
                }

                if ($vehicleName !== null || $driverName !== null) {
                    $picked = ($this->addPickedNames)($actor, $property, TransportMode::Road, $vehicleName, $driverName === null ? [] : [$driverName], $vehicleRegistration, $driverName === null || $driverPhone === null ? [] : [AddPickedNames::key($driverName) => $driverPhone], $vehicleSeats);
                    $vehicleId = $vehicleName === null ? $vehicleId : $picked['vehicleId'];
                    $driverId = $driverName === null ? $driverId : $picked['crewIds'][AddPickedNames::key($driverName)];
                }

                $currentDriverId = $locked?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id;

                if ($vehicleId !== null && $vehicleId !== $locked?->vehicle_id
                    && ! TransportVehicle::query()->ofMode(TransportMode::Road)->where('property_id', $property->id)->where('active', true)->whereKey($vehicleId)->exists()) {
                    throw new VanJobRefused(UnitTransferResult::REFUSAL_VEHICLE_NOT_FOUND);
                }

                if ($driverId !== null && $driverId !== $currentDriverId
                    && ! TransportCrewMember::query()->where('property_id', $property->id)->where('active', true)->whereKey($driverId)->exists()) {
                    throw new VanJobRefused(UnitTransferResult::REFUSAL_DRIVER_NOT_FOUND);
                }

                $run = $locked ?? new TransportRun([
                    'mode' => TransportMode::Road,
                    'property_id' => $property->id,
                    'date' => $date->toDateString(),
                    'kind' => RunKind::Job,
                ]);
                $run->fill([
                    'job_type' => $type->value,
                    'leaves_at' => substr($leavesAt, 0, 5).':00',
                    'vehicle_id' => $vehicleId,
                    'note' => filled($note) ? trim((string) $note) : null,
                ])->save();

                // Clear the old driver first, so the one-in-charge index never sees two rows during the sync.
                $run->crew()->newPivotQuery()->where('in_charge', true)->update(['in_charge' => false]);
                $run->crew()->sync($driverId === null ? [] : [$driverId => ['in_charge' => true]]);

                activity()
                    ->performedOn($property)
                    ->causedBy($actor)
                    ->event('van_job.saved')
                    ->withProperties([
                        'property_id' => $property->id,
                        'transport_run_id' => $run->id,
                        'date' => $date->toDateString(),
                        'job_type' => $type->value,
                        'leaves_at' => substr($leavesAt, 0, 5),
                        'vehicle_id' => $vehicleId,
                        'driver_id' => $driverId,
                        'note' => $run->note,
                        'added' => $locked === null,
                    ])
                    ->log($locked === null ? 'Van job added' : 'Van job changed');

                return VanJobResult::done($run);
            });
        } catch (VanJobRefused $refused) {
            return VanJobResult::refused($refused->getMessage());
        }
    }
}
