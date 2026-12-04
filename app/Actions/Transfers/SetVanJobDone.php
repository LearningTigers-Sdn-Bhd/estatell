<?php

namespace App\Actions\Transfers;

use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetVanJobDone
{
    /**
     * Tick or untick Done on a van job, recording who and when. It works on past dates too, like the transfer tick. A
     * repeated click changes and logs nothing. Logs `van_job.done` or `van_job.undone`. See
     * docs/24-transportation/07-runs.md#jobs.
     */
    public function __invoke(User $actor, TransportRun $job, bool $done): VanJobResult
    {
        $property = Property::query()->findOrFail($job->property_id);

        return DB::transaction(function () use ($actor, $property, $job, $done): VanJobResult {
            $locked = TransportRun::query()
                ->ofMode(TransportMode::Road)
                ->where('property_id', $property->id)
                ->where('kind', RunKind::Job->value)
                ->lockForUpdate()
                ->find($job->id);

            if ($locked === null) {
                return VanJobResult::refused(VanJobResult::REFUSAL_JOB_NOT_FOUND);
            }

            if (($locked->done_at !== null) === $done) {
                return VanJobResult::done($locked);
            }

            $locked->update([
                'done_at' => $done ? now() : null,
                'done_by' => $done ? $actor->id : null,
            ]);

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event($done ? 'van_job.done' : 'van_job.undone')
                ->withProperties([
                    'property_id' => $property->id,
                    'transport_run_id' => $locked->id,
                    'date' => $locked->date->toDateString(),
                    'job_type' => $locked->job_type?->value,
                ])
                ->log($done ? 'Van job done' : 'Van job not done');

            return VanJobResult::done($locked);
        });
    }
}
