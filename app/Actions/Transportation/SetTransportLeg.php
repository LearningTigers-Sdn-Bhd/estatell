<?php

namespace App\Actions\Transportation;

use App\Actions\Transfers\PlaceTransferOnRun;
use App\Data\Transportation\TransportLegData;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\TransportDeparture;
use App\Models\UnitTransportLeg;
use App\Models\User;
use App\Services\Transportation\LegRefusal;
use App\Services\Transportation\TransportLegAccess;
use Illuminate\Support\Facades\DB;

class SetTransportLeg
{
    public function __construct(
        private TransportLegAccess $access,
        private SyncLegCharge $syncLegCharge,
        private PlaceTransferOnRun $placeOnRun,
    ) {}

    /**
     * Set one leg of a unit: its mode, direction and charge type and the fields of that mode. The mode's strategy checks
     * the input and works out the columns and the unit's time (`TransportStrategy::plan`). The leg row is updated in
     * place, so its id and charge links stay. A set that changes nothing writes and logs nothing.
     *
     * Lock order is the departure (shared), then the unit, the same as `UpdateBoatDeparture`, so the two cannot deadlock.
     * The charge is synced only when the charge type, route or departure changes (`SyncLegCharge`); a charge refusal
     * rolls everything back. Logs `reservation.transport_leg_set`. The routes check `reservations.manage`; this checks
     * the mode is on for other callers (bookings, Add unit). Replaced `SetTransportLeg` and `SetTransportLeg` in step 11.
     * See docs/24-transportation/07-transportation.md#transport-tab.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, TransportLegData $data): TransportLegResult
    {
        $property = Property::query()->findOrFail($unit->property_id);

        if (! Transportation::allows($property, $data->mode)) {
            return TransportLegResult::refused(TransportLegResult::REFUSAL_MODE_OFF);
        }

        try {
            return DB::transaction(fn (): TransportLegResult => $this->save($actor, $property, $unit, $data));
        } catch (TransportLegRefused $refused) {
            return TransportLegResult::refused($refused->refusal, $refused->detail);
        }
    }

    private function save(?User $actor, Property $property, ReservationUnit $unit, TransportLegData $data): TransportLegResult
    {
        if ($data->departureId !== null) {
            TransportDeparture::query()->whereKey($data->departureId)->sharedLock()->first();
        }

        $locked = ReservationUnit::query()->with('reservation')->lockForUpdate()->findOrFail($unit->id);
        $refusal = $this->access->refusalFor($locked, $data->mode, $data->direction);

        if ($refusal !== null) {
            return TransportLegResult::refused($refusal);
        }

        $existing = UnitTransportLeg::query()
            ->with('transportRun.crew')
            ->where('reservation_unit_id', $locked->id)
            ->ofMode($data->mode)
            ->where('direction', $data->direction->value)
            ->first();

        $plan = $data->mode->strategy()->plan($property, $locked, $data, $existing);

        if ($plan instanceof LegRefusal) {
            return TransportLegResult::refused($plan->code, $plan->detail);
        }

        $timeColumn = $data->direction->unitTimeColumn();
        $timeChanges = $plan->unitTime !== null && substr((string) $locked->{$timeColumn}, 0, 5) !== substr($plan->unitTime, 0, 5);
        $changed = collect($plan->attributes)->filter(fn (mixed $value, string $column): bool => $existing === null || (string) $existing->getRawOriginal($column) !== (string) $value);

        if ($existing !== null && $changed->isEmpty() && ! $timeChanges) {
            return TransportLegResult::done();
        }

        $chargeChanges = $existing === null || $changed->keys()->intersect(['charge_type', 'transport_route_id', 'transport_departure_id'])->isNotEmpty();

        $leg = UnitTransportLeg::query()->updateOrCreate(
            ['reservation_unit_id' => $locked->id, 'mode' => $data->mode->value, 'direction' => $data->direction->value],
            [
                'property_id' => $locked->property_id,
                ...($plan->resetsRun ? ['ticked_at' => null, 'ticked_by' => null, 'transport_run_id' => null] : []),
                ...$plan->attributes,
            ],
        );

        if ($plan->keepsVanRun && $existing?->transportRun !== null) {
            ($this->placeOnRun)(
                $leg,
                $existing->transportRun->vehicle_id,
                $existing->transportRun->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id,
            );
        }

        if ($plan->unitTime !== null) {
            $locked->update([$timeColumn => $plan->unitTime]);
        }

        $charge = $chargeChanges ? ($this->syncLegCharge)($actor, $locked, $leg) : TransportLegResult::done();

        if ($charge->isRefused()) {
            throw new TransportLegRefused((string) $charge->refusal);
        }

        activity()
            ->performedOn($locked->reservation)
            ->causedBy($actor)
            ->event('reservation.transport_leg_set')
            ->withProperties([
                'property_id' => $locked->property_id,
                'reservation_unit_id' => $locked->id,
                'mode' => $data->mode->value,
                'direction' => $data->direction->value,
                'charge_type' => $data->chargeType->value,
                ...$plan->log,
            ])
            ->log($plan->summary);

        return TransportLegResult::done($charge->postedChargeKept);
    }
}
