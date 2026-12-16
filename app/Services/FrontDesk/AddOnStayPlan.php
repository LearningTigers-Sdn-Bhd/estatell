<?php

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\StayChoices;
use App\Enums\ChargingUnit;
use App\Models\ReservationUnit;
use App\Models\UnitAddOn;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What new stay dates do to a unit's dated add-ons that are not nightly (a cake on day 2, a tour on day 3), read only.
 * `ShiftAddOnsWithStay` applies it and the Change dates previews show it. Nightly rows are not here: they belong to
 * their night, so `ChangeUnitDates` removes those of removed nights and adds rows for new nights.
 *
 * Only unposted rows dated on or after the business date count. A transfer or boat fare (linked to a transport leg) is
 * left out: it follows its leg (`SyncLegCharge`). When the arrival moves, a row moves by the same number
 * of days when that date is inside the new stay (arrival, or the business date when later, to departure day). Otherwise
 * it stays on its date when that date is inside the new stay, and is removed when it is not. With the arrival unchanged
 * (or `$followArrival` false, for a guest who came before the booked arrival) only rows outside the new stay change:
 * they are removed. A staff choice (`StayChoices`) takes the place of all this for its row: move to the chosen date,
 * keep, or remove. A chosen date outside the new stay is marked as a problem. See docs/12-reservations/04-add-ons.md.
 */
class AddOnStayPlan
{
    /**
     * @return list<AddOnStayChange>
     */
    public function plan(ReservationUnit $unit, CarbonInterface $newArrival, CarbonInterface $newDeparture, CarbonInterface $businessDate, bool $followArrival = true, ?StayChoices $choices = null): array
    {
        $today = CarbonImmutable::instance($businessDate)->toDateString();
        $from = max(CarbonImmutable::instance($newArrival)->toDateString(), $today);
        $until = CarbonImmutable::instance($newDeparture)->toDateString();
        $shift = $followArrival ? (int) $unit->arrival_date->toImmutable()->startOfDay()->diffInDays(CarbonImmutable::instance($newArrival)->startOfDay(), false) : 0;
        $fits = fn (string $date): bool => $date >= $from && $date <= $until;

        $rows = UnitAddOn::query()
            ->where('reservation_unit_id', $unit->id)
            ->whereNull('folio_line_id')
            ->whereNotNull('service_date')
            ->whereDate('service_date', '>=', $today)
            ->whereHas('chargeItem', fn ($item) => $item->whereNotIn('charging_unit', [ChargingUnit::PerNight->value, ChargingUnit::PerGuestNight->value]))
            ->whereDoesntHave('legLinks')
            ->with('chargeItem:id,name')
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();
        $changes = [];

        foreach ($rows as $row) {
            /** @var UnitAddOn $row */
            $date = (string) $row->service_date?->toDateString();

            if ($choices?->isAddOnSettled($row->id)) {
                continue;
            }

            $choice = $choices?->addOn($row->id);

            if ($choice !== null) {
                $chosenDate = $choice['outcome'] === StayChoices::MOVE ? (string) $choice['date'] : $date;
                $problem = $fits($chosenDate) ? null : AddOnStayChange::PROBLEM_OUTSIDE;
                $changes[] = match (true) {
                    $choice['outcome'] === StayChoices::DROP => new AddOnStayChange($row, AddOnStayChange::REMOVE, chosen: true),
                    $chosenDate === $date => new AddOnStayChange($row, AddOnStayChange::KEEP, chosen: true, problem: $problem),
                    default => new AddOnStayChange($row, AddOnStayChange::MOVE, $chosenDate, chosen: true, problem: $problem),
                };

                continue;
            }

            $to = CarbonImmutable::parse($date)->addDays($shift)->toDateString();

            $change = match (true) {
                $shift !== 0 && $fits($to) => new AddOnStayChange($row, AddOnStayChange::MOVE, $to),
                $fits($date) => $shift === 0 ? null : new AddOnStayChange($row, AddOnStayChange::KEEP),
                default => new AddOnStayChange($row, AddOnStayChange::REMOVE),
            };

            if ($change !== null) {
                $changes[] = $change;
            }
        }

        return $changes;
    }
}
