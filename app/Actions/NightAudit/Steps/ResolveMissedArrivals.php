<?php

namespace App\Actions\NightAudit\Steps;

use App\Actions\FrontDesk\ChargeNoShowNights;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\NightAudit\RecordAuditException;
use App\Enums\AuditExceptionType;
use App\Enums\AuditStep;
use App\Enums\MissedArrivalPolicy;
use App\Enums\StayType;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Models\FolioLine;
use App\Models\NightAudit;
use App\Models\ReservationUnit;
use App\Models\RoomRevenuePolicy;
use App\Services\Catalogues\NoShowNights;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class ResolveMissedArrivals implements AuditStepRunner
{
    public function __construct(
        private MarkNoShow $markNoShow,
        private RecordAuditException $recordAuditException,
        private NoShowNights $noShowNights,
        private ChargeNoShowNights $chargeNoShowNights,
    ) {}

    /**
     * Apply `missed_arrival_policy`. With Mark no-show, every Confirmed unit that arrives on or before the business
     * date and is not marked `late_arrival_expected` goes through `MarkNoShow` (the no-show fee and the release of its
     * rooms). When the no-show policy holds the stay (Nightly) and the unit has nights after the business date,
     * the unit stays Confirmed with its rooms held: only that night is charged (`ChargeNoShowNights`). On its last
     * night it goes through `MarkNoShow`. With Keep as late arrival the step does nothing. A refusal becomes an
     * exception row.
     */
    public function run(NightAudit $audit, CarbonImmutable $date): StepOutcome
    {
        if ($audit->property->settings->missed_arrival_policy !== MissedArrivalPolicy::MarkNoShow) {
            return new StepOutcome;
        }

        $policy = RoomRevenuePolicy::query()->where('property_id', $audit->property_id)->where('code', SystemTransactionCode::NoShowRevenue)->first();
        $holdsStay = $policy !== null && $this->noShowNights->holdsStay($policy);
        $processed = 0;
        $failed = 0;

        ReservationUnit::query()
            ->where('property_id', $audit->property_id)
            ->where('status', UnitStatus::Confirmed->value)
            ->whereDate('arrival_date', '<=', $date->toDateString())
            ->where('late_arrival_expected', false)
            ->chunkById(100, function (Collection $units) use ($audit, $date, $policy, $holdsStay, &$processed, &$failed): void {
                foreach ($units as $unit) {
                    try {
                        $refusal = $holdsStay && $this->hasNightsAfter($unit, $date)
                            ? $this->chargeMissedNight($unit, $policy, $date)
                            : ($this->markNoShow)(null, $unit)->refusal;
                    } catch (Throwable $exception) {
                        report($exception);
                        $refusal = $exception->getMessage();
                    }

                    if ($refusal === null) {
                        $processed++;

                        continue;
                    }

                    $failed++;
                    ($this->recordAuditException)($audit, AuditStep::ResolveMissedArrivals, AuditExceptionType::MissedArrival, $refusal, $unit->id);
                }
            });

        return new StepOutcome($processed, $failed);
    }

    private function hasNightsAfter(ReservationUnit $unit, CarbonImmutable $date): bool
    {
        return $unit->stay_type !== StayType::DayUse && $unit->departure_date->toDateString() > $date->addDay()->toDateString();
    }

    /**
     * Charge the night the guest missed and keep the rest of the stay. Returns the refusal, or null.
     */
    private function chargeMissedNight(ReservationUnit $unit, RoomRevenuePolicy $policy, CarbonImmutable $date): ?string
    {
        return DB::transaction(function () use ($unit, $policy, $date): ?string {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);

            if ($locked->status !== UnitStatus::Confirmed) {
                return null;
            }

            $result = ($this->chargeNoShowNights)(null, $locked, $policy, $date);

            if ($result->isRefused()) {
                return $result->refusal;
            }

            activity()
                ->performedOn($locked->reservation)
                ->event('reservation.unit_no_show_night')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'fee_folio_line_ids' => array_map(fn (FolioLine $line): int => $line->id, $result->lines),
                    'business_date' => $date->toDateString(),
                ])
                ->log('Night missed, rest of the stay kept');

            return null;
        });
    }
}
