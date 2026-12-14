<?php

namespace App\Actions\FrontDesk;

use App\Actions\Folio\PostingResult;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use App\Models\RoomRevenuePolicy;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Catalogues\NoShowNights;
use App\Services\Catalogues\PolicyChargeCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ChargeNoShowNights
{
    public function __construct(
        private NoShowNights $noShowNights,
        private PolicyChargeCalculator $policyChargeCalculator,
        private PostUnitPolicyFee $postUnitPolicyFee,
    ) {}

    /**
     * Charge each night up to the business date that the guest missed and that is not marked yet, then mark those
     * nights `no_show`, so a late check-in (`PostMissedNights`) does not charge them again as room nights. Each fee is
     * one line, keyed `no_show_night:{unit_night_id}` with the night as its service date. A zero fee (a Free policy, or
     * `$doNotCharge`) posts nothing but still marks the night. The caller holds the unit row lock. A refusal of any
     * night rolls back every night and returns that refusal.
     *
     * @return PostingResult the charge lines, without their tax children
     */
    public function __invoke(?User $actor, ReservationUnit $unit, RoomRevenuePolicy $policy, CarbonImmutable $businessDate, bool $doNotCharge = false): PostingResult
    {
        DB::beginTransaction();

        try {
            $nights = $this->noShowNights->missed($unit, $businessDate);
            $lines = [];

            foreach ($nights as $night) {
                $line = $doNotCharge ? null : $this->charge($actor, $unit, $policy, $night, $businessDate);

                if ($line instanceof PostingResult) {
                    DB::rollBack();

                    return $line;
                }

                if ($line !== null) {
                    $lines[] = $line;
                }
            }

            UnitNight::query()->whereKey($nights->modelKeys())->update(['no_show' => true]);

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return PostingResult::posted($lines);
    }

    /**
     * The fee line of one night, null for a zero fee, or the refusal.
     */
    private function charge(?User $actor, ReservationUnit $unit, RoomRevenuePolicy $policy, UnitNight $night, CarbonImmutable $businessDate): FolioLine|PostingResult|null
    {
        $fee = $this->policyChargeCalculator->nightCharge($policy, $unit, $night);

        if ($fee->isZero()) {
            return null;
        }

        $nightDate = $night->date->toDateString();
        $posted = ($this->postUnitPolicyFee)($actor, $unit, $policy, $fee, __('No-show fee, night of :date', ['date' => $night->date->format('j M Y')]), 'no_show', $businessDate->toDateString(), 'no_show_night:'.$night->id, $nightDate);

        return $posted->isRefused() ? $posted : $posted->line();
    }
}
