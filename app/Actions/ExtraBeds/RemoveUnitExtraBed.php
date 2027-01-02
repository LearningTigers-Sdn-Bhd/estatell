<?php

namespace App\Actions\ExtraBeds;

use App\Enums\UnitStatus;
use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;
use App\Models\User;
use App\Services\ExtraBeds\ExtraBedParty;
use App\Services\ExtraBeds\ExtraBedToday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RemoveUnitExtraBed
{
    public function __construct(
        private ExtraBedToday $extraBedToday,
        private ExtraBedParty $party,
        private SyncExtraBedCharges $syncCharges,
    ) {}

    /**
     * Take an extra bed out of a room. A bed not used yet is deleted with its charges, unless the room's guests need it
     * to fit (`extra_bed_needed`: change the guests first). A bed already used stays as history and ends on the business
     * date, or after its last charged night; the nights after that are not charged. A refusal writes and logs nothing.
     * See docs/39-extra-beds/01-overview.md#change-and-remove.
     */
    public function __invoke(User $actor, UnitExtraBed $bed): UnitExtraBedResult
    {
        return DB::transaction(function () use ($actor, $bed): UnitExtraBedResult {
            $unit = ReservationUnit::query()->with(['property', 'roomType'])->lockForUpdate()->findOrFail($bed->reservation_unit_id);
            $locked = $unit->extraBeds()->with('extraBed')->lockForUpdate()->find($bed->id);

            if ($locked === null) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_NOT_FOUND);
            }

            if (! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_UNIT_NOT_OPEN);
            }

            $businessDate = $this->extraBedToday->date($unit->property);
            $lastCharged = $locked->addOns()->whereNotNull('folio_line_id')->whereDoesntHave('folioLine.reversal')->max('service_date');
            $end = $lastCharged === null ? $businessDate : $businessDate->max(CarbonImmutable::parse((string) $lastCharged)->addDay());
            $isUsed = $lastCharged !== null || ($unit->status === UnitStatus::CheckedIn && $locked->starts_on->lt($businessDate));

            if ($isUsed && $end->gte($locked->ends_on)) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_NIGHTS_CHARGED);
            }

            if (! $isUsed && ! $this->party->fits($unit, $unit->adults, $unit->children, $this->party->beds($unit, $locked->id))) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_GUESTS_NEED_BED);
            }

            $properties = [
                'property_id' => $unit->property_id,
                'reservation_unit_id' => $unit->id,
                'unit_extra_bed_id' => $locked->id,
                'charge_item_id' => $locked->extraBed->charge_item_id,
                'starts_on' => $locked->starts_on->toDateString(),
                'ends_on' => ($isUsed ? $end : $locked->ends_on)->toDateString(),
                'unit_amount' => $locked->unit_amount,
            ];

            if ($isUsed) {
                $locked->update(['ends_on' => $end->toDateString()]);
                ($this->syncCharges)($locked->refresh(), $businessDate);
            } else {
                $locked->addOns()->whereNull('folio_line_id')->delete();
                $locked->delete();
            }

            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('reservation.extra_bed_removed')
                ->withProperties($properties)
                ->log('Extra bed removed from unit');

            return UnitExtraBedResult::done($isUsed ? $locked : null);
        });
    }
}
