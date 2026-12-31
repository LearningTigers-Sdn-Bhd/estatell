<?php

namespace App\Actions\Folio;

use App\Enums\UnitStatus;
use App\Models\Folio;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\NightPricePlan;
use Illuminate\Support\Facades\DB;

class CorrectNightCharges
{
    public function __construct(
        private ReverseLine $reverseLine,
        private PostNightLines $postNightLines,
        private CloseSettledUnitFolio $closeSettledUnitFolio,
    ) {}

    /**
     * Reverse the live lines of every charged night of a checked plan and post the night again on the business date
     * under `night:{id}:fix:{n}`, so the audit, which finds `night:{id}`, never charges it twice. No checks: the caller
     * (`ChangeNightPrice`, `UpdatePriceParts`) holds the locks, planned with `NightPriceChangePreview` and saved the
     * nights first. The folios of a checked-out unit that are settled again close.
     */
    public function __invoke(User $actor, ReservationUnit $unit, NightPricePlan $plan, ?int $stayDiscountCodeId = null): void
    {
        DB::transaction(function () use ($actor, $unit, $plan, $stayDiscountCodeId): void {
            $touched = [];

            foreach ($plan->nights as $planned) {
                if (! $planned->charged) {
                    continue;
                }

                foreach ($planned->liveLines as $line) {
                    $this->reverseLine->post($actor, $line, (string) $plan->businessDate, null);
                    $touched[$line->folio_id] = true;
                }

                $lines = ($this->postNightLines)(
                    $actor,
                    $unit,
                    $planned->night,
                    $planned->quote,
                    $planned->targets,
                    (string) $plan->businessDate,
                    $stayDiscountCodeId,
                    __(':description · night of :date, corrected', ['description' => $planned->quote->charges[0]->description, 'date' => $planned->night->date->translatedFormat('j M')]),
                );

                foreach ($lines as $line) {
                    $touched[$line->folio_id] = true;
                }
            }

            if ($unit->status === UnitStatus::CheckedOut) {
                Folio::query()->whereIn('id', array_keys($touched))->orderBy('id')->get()->each(fn (Folio $folio) => ($this->closeSettledUnitFolio)($actor, $folio));
            }
        });
    }
}
