<?php

namespace App\Actions\ExtraBeds;

use App\Enums\UnitStatus;
use App\Models\ExtraBed;
use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;
use App\Models\User;
use App\Services\ExtraBeds\ExtraBedAvailability;
use App\Services\ExtraBeds\ExtraBedToday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class UpdateUnitExtraBed
{
    public function __construct(
        private ExtraBedToday $extraBedToday,
        private ExtraBedAvailability $availability,
        private SyncExtraBedCharges $syncCharges,
    ) {}

    /**
     * Change the nights, the price per night and the guest of an assigned bed. A bed already in the room keeps its
     * first night, and its last night cannot go before the business date or before a charged night (reverse the charge
     * first). A new price reaches the nights not charged yet. A refusal writes and logs nothing.
     * See docs/39-extra-beds/01-overview.md#change-and-remove.
     */
    public function __invoke(User $actor, UnitExtraBed $bed, CarbonImmutable $startsOn, CarbonImmutable $endsOn, string $unitAmount, ?int $unitGuestId): UnitExtraBedResult
    {
        return DB::transaction(function () use ($actor, $bed, $startsOn, $endsOn, $unitAmount, $unitGuestId): UnitExtraBedResult {
            $unit = ReservationUnit::query()->with('property')->lockForUpdate()->findOrFail($bed->reservation_unit_id);
            $extraBed = ExtraBed::query()->lockForUpdate()->findOrFail($bed->extra_bed_id);
            $locked = $unit->extraBeds()->lockForUpdate()->find($bed->id);

            if ($locked === null) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_NOT_FOUND);
            }

            if (! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_UNIT_NOT_OPEN);
            }

            $start = $startsOn->toDateString();
            $end = $endsOn->toDateString();
            $businessDate = $this->extraBedToday->date($unit->property);
            $today = $businessDate->toDateString();

            if ($end <= $start || $start < $unit->arrival_date->toDateString() || $end > $unit->departure_date->toDateString()) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_DATES_INVALID);
            }

            if ($start !== $locked->starts_on->toDateString()) {
                if ($locked->starts_on->toDateString() < $today) {
                    return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_STARTED);
                }

                if ($start < $today) {
                    return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_DATES_IN_PAST);
                }
            }

            if ($end !== $locked->ends_on->toDateString() && $end < $today) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_DATES_IN_PAST);
            }

            $chargedOutside = $locked->addOns()
                ->whereNotNull('folio_line_id')
                ->whereDoesntHave('folioLine.reversal')
                ->where(fn ($query) => $query->whereDate('service_date', '<', $start)->orWhereDate('service_date', '>=', $end))
                ->exists();

            if ($chargedOutside) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_NIGHTS_CHARGED);
            }

            if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $unitAmount) !== 1) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_AMOUNT_INVALID);
            }

            if ($unitGuestId !== null && $unit->guests()->whereKey($unitGuestId)->doesntExist()) {
                return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_GUEST_NOT_IN_UNIT);
            }

            // Only new nights are checked. The bed already holds its own nights.
            foreach ([[$start, min($end, $locked->starts_on->toDateString())], [max($start, $locked->ends_on->toDateString()), $end]] as [$from, $to]) {
                $fullNight = $from < $to ? $this->availability->firstFullNight($extraBed, CarbonImmutable::parse($from), CarbonImmutable::parse($to), $locked->id) : null;

                if ($fullNight !== null) {
                    return UnitExtraBedResult::refused(UnitExtraBedResult::REFUSAL_FULL, $fullNight);
                }
            }

            $locked->fill(['starts_on' => $start, 'ends_on' => $end, 'unit_amount' => $unitAmount, 'unit_guest_id' => $unitGuestId]);

            if (! $locked->isDirty()) {
                return UnitExtraBedResult::done($locked);
            }

            $locked->save();
            ($this->syncCharges)($locked->refresh(), $businessDate);

            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('reservation.extra_bed_changed')
                ->withProperties([
                    'property_id' => $unit->property_id,
                    'reservation_unit_id' => $unit->id,
                    'unit_extra_bed_id' => $locked->id,
                    'charge_item_id' => $extraBed->charge_item_id,
                    'starts_on' => $start,
                    'ends_on' => $end,
                    'unit_amount' => $locked->unit_amount,
                ])
                ->log('Extra bed of unit changed');

            return UnitExtraBedResult::done($locked);
        });
    }
}
