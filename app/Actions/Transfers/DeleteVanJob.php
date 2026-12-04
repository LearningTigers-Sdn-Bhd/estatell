<?php

namespace App\Actions\Transfers;

use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportRun;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Illuminate\Support\Facades\DB;

class DeleteVanJob
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    /**
     * Delete a van job that is not done. Refused for a done job (`job_done`), a job that is gone (`job_not_found`) and a
     * date before the business date (`date_closed`). Its driver row goes with it. Logs `van_job.deleted`. See
     * docs/24-transportation/07-runs.md#jobs.
     */
    public function __invoke(User $actor, TransportRun $job): VanJobResult
    {
        $property = Property::query()->findOrFail($job->property_id);

        if ($job->date->toDateString() < ($this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property))->toDateString()) {
            return VanJobResult::refused(VanJobResult::REFUSAL_DATE_CLOSED);
        }

        return DB::transaction(function () use ($actor, $property, $job): VanJobResult {
            $locked = TransportRun::query()
                ->ofMode(TransportMode::Road)
                ->where('property_id', $property->id)
                ->where('kind', RunKind::Job->value)
                ->lockForUpdate()
                ->find($job->id);

            if ($locked === null) {
                return VanJobResult::refused(VanJobResult::REFUSAL_JOB_NOT_FOUND);
            }

            if ($locked->done_at !== null) {
                return VanJobResult::refused(VanJobResult::REFUSAL_JOB_DONE);
            }

            $locked->delete();

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('van_job.deleted')
                ->withProperties([
                    'property_id' => $property->id,
                    'transport_run_id' => $locked->id,
                    'date' => $locked->date->toDateString(),
                    'job_type' => $locked->job_type?->value,
                    'vehicle_id' => $locked->vehicle_id,
                ])
                ->log('Van job deleted');

            return VanJobResult::done();
        });
    }
}
