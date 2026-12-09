<?php

namespace App\Actions\Transfers;

use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetTransportRunGuide
{
    /**
     * Make `$guide` the van run's only crew member not in charge, or remove the guide with null. A guide who is also the
     * run's driver is not added twice. A guide who is not already on the run must be an available crew member of the
     * run's property, else `guide_not_found`. The caller loads the guide once for all its runs. Logs `van_run.guide_set`
     * when the crew changes. Returns null when done, else the refusal. See
     * docs/24-transportation/09-transfers-page.md#put-on-a-van.
     */
    public function __invoke(User $actor, TransportRun $run, ?TransportCrewMember $guide): ?string
    {
        $run->loadMissing('crew');
        $driverId = $run->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id;
        $wanted = $guide === null || $guide->id === $driverId ? [] : [$guide->id];
        $current = $run->crew->reject(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)->modelKeys();

        if ($current === $wanted) {
            return null;
        }

        if ($wanted !== [] && ! in_array($guide->id, $current, true)
            && ($guide->property_id !== $run->property_id || ! $guide->active || $guide->trashed())) {
            return UnitTransferResult::REFUSAL_GUIDE_NOT_FOUND;
        }

        DB::transaction(function () use ($actor, $run, $current, $wanted, $guide): void {
            $run->crew()->detach($current);

            if ($wanted !== []) {
                $run->crew()->attach($guide->id, ['in_charge' => false]);
            }

            activity()
                ->performedOn($run)
                ->causedBy($actor)
                ->event('van_run.guide_set')
                ->withProperties(['property_id' => $run->property_id, 'transport_crew_id' => $wanted === [] ? null : $guide->id])
                ->log($wanted === [] ? __('Guide removed from the van run.') : __('Guide set: :name.', ['name' => $guide->name]));
        });

        return null;
    }
}
