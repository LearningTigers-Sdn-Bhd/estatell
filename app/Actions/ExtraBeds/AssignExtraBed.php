<?php

namespace App\Actions\ExtraBeds;

use App\Actions\Reservations\ChangeUnitParty;
use App\Data\ExtraBeds\NewUnitExtraBedData;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\ExtraBed;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\ExtraBeds\ExtraBedAvailability;
use App\Services\ExtraBeds\ExtraBedToday;
use App\Services\Reservations\ReservationRefusals;
use Illuminate\Support\Facades\DB;

class AssignExtraBed
{
    public function __construct(
        private ExtraBedToday $extraBedToday,
        private ExtraBedAvailability $availability,
        private SyncExtraBedCharges $syncCharges,
        private ChangeUnitParty $changeUnitParty,
        private ReservationRefusals $refusals,
    ) {}

    /**
     * Put one extra bed in a room for some nights of its stay, and write its nightly charges. The unit row is locked
     * first, then the type's row, so two staff cannot take the last bed. With `addAdult` or `addChildAge` the room also
     * takes one more guest through `ChangeUnitParty`, after the bed exists, so the guest may be past the room's limit;
     * a refusal there rolls the bed back too. A refusal writes and logs nothing. The route checks
     * `reservations.manage`. See docs/39-extra-beds/01-overview.md#assign.
     */
    public function __invoke(User $actor, ReservationUnit $unit, NewUnitExtraBedData $data): UnitExtraBedResult
    {
        try {
            return DB::transaction(fn (): UnitExtraBedResult => $this->assign($actor, $unit, $data));
        } catch (UnitExtraBedRefused $refused) {
            return $refused->result;
        }
    }

    private function assign(User $actor, ReservationUnit $unit, NewUnitExtraBedData $data): UnitExtraBedResult
    {
        $locked = ReservationUnit::query()->with(['roomType', 'property'])->lockForUpdate()->findOrFail($unit->id);

        if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_UNIT_NOT_OPEN);
        }

        if ($locked->stay_type === StayType::DayUse || $locked->roomType->sell_unit === SellUnit::Bed) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_NOT_FOR_UNIT);
        }

        $extraBed = ExtraBed::query()->where('property_id', $locked->property_id)->active()->with('chargeItem')->lockForUpdate()->find($data->extraBedId);

        if ($extraBed === null) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_NOT_FOUND);
        }

        $startsOn = $data->startsOn->startOfDay();
        $endsOn = $data->endsOn->startOfDay();
        $businessDate = $this->extraBedToday->date($locked->property);

        if ($endsOn->lte($startsOn) || $startsOn->toDateString() < $locked->arrival_date->toDateString() || $endsOn->toDateString() > $locked->departure_date->toDateString()) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_DATES_INVALID);
        }

        if ($startsOn->toDateString() < $businessDate->toDateString()) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_DATES_IN_PAST);
        }

        $amount = $data->unitAmount ?? $extraBed->chargeItem->default_amount ?? '0';

        if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $amount) !== 1) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_AMOUNT_INVALID);
        }

        if ($data->unitGuestId !== null && $locked->guests()->whereKey($data->unitGuestId)->doesntExist()) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_GUEST_NOT_IN_UNIT);
        }

        $fullNight = $this->availability->firstFullNight($extraBed, $startsOn, $endsOn);

        if ($fullNight !== null) {
            return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_FULL, $fullNight);
        }

        $bed = $locked->extraBeds()->create([
            'extra_bed_id' => $extraBed->id,
            'unit_guest_id' => $data->unitGuestId,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'unit_amount' => $amount,
        ])->refresh();
        ($this->syncCharges)($bed, $businessDate);

        activity()
            ->performedOn($locked->reservation)
            ->causedBy($actor)
            ->event('reservation.extra_bed_assigned')
            ->withProperties([
                'property_id' => $locked->property_id,
                'reservation_unit_id' => $locked->id,
                'unit_extra_bed_id' => $bed->id,
                'charge_item_id' => $extraBed->charge_item_id,
                'starts_on' => $bed->starts_on->toDateString(),
                'ends_on' => $bed->ends_on->toDateString(),
                'unit_amount' => $bed->unit_amount,
            ])
            ->log('Extra bed assigned to unit');

        if ($data->addAdult || $data->addChildAge !== null) {
            $ages = array_values($locked->childAges()->pluck('age')->map(fn (mixed $age): int => (int) $age)->all());
            $party = ($this->changeUnitParty)(
                $actor,
                $locked,
                $locked->adults + ($data->addAdult ? 1 : 0),
                $data->addChildAge === null ? $ages : [...$ages, $data->addChildAge],
            );

            if ($party->isRefused()) {
                throw new UnitExtraBedRefused(UnitExtraBedResult::refused(
                    UnitExtraBedResult::REFUSAL_PARTY,
                    $this->refusals->partyMessage((string) $party->refusal, $party->detail),
                ));
            }
        }

        return UnitExtraBedResult::done($bed);
    }
}
