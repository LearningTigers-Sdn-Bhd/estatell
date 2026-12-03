<?php

use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\FrontDesk\CheckOutUnit;
use App\Actions\NightAudit\RunNightAudit;
use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Reservations\AssignBed;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Enums\AgeBandPricing;
use App\Enums\AuditTrigger;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Enums\UnitStatus;
use App\Models\Bed;
use App\Models\BusinessDate;
use App\Models\FolioLine;
use App\Models\PackagePrice;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlanChildPrice;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Folio\FolioBalance;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/PackageSetup.php';
require_once __DIR__.'/../Support/DayUseSetup.php';

/**
 * A family of 2 adults and a child of 8 in Kinabatangan's dorm on a package with pax tiers (2 pax 400.00 a bed, 3–5
 * pax 350.00; a child 80%): one bed each, the child's a bed of its own. The stay runs through check-in, two night
 * audits and check-out like any other.
 */
test('a package family in a dorm, with a child bed and a pax tier, checks in, runs two audits and checks out', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    seedDayUseCodes($kinabatangan);
    $dorm = RoomType::factory()->for($kinabatangan)->create(['sell_unit' => SellUnit::Bed]);
    $beds = Bed::factory()->count(4)->create(['room_id' => Room::factory()->for($kinabatangan)->create(['room_type_id' => $dorm->id])->id]);
    $setup['plan']->roomTypes()->attach($dorm);
    $child = PropertyAgeGroup::factory()->create(['property_id' => $kinabatangan->id, 'label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $child->id, 'pricing' => AgeBandPricing::Percent, 'value' => '80']);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $dorm->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'max_pax' => 2, 'amount' => '400.00']);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $dorm->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'min_pax' => 3, 'max_pax' => 5, 'amount' => '350.00']);

    $result = app(CreatePackageBooking::class)($setup['manager'], $kinabatangan, packageBookingData($setup, legs: [
        new PackageLegInputData(propertyId: $kinabatangan->id, arrivalDate: CarbonImmutable::parse('2026-10-14'), departureDate: CarbonImmutable::parse('2026-10-16'), lines: PackageLineInputData::forRoom($dorm, $dorm->id, 2, [8])),
    ]));

    expect($result->isRefused())->toBeFalse();

    $seller = $result->seller;
    $units = $seller->units()->orderBy('id')->get();

    expect($units->map(fn (ReservationUnit $unit) => [$unit->adults, $unit->children])->all())->toBe([[1, 0], [1, 0], [0, 1]])
        ->and(app(FolioBalance::class)->forReservations([$seller->id])[$seller->id])->toBe('0.00');

    foreach ($units as $index => $unit) {
        expect(app(AssignBed::class)($setup['manager'], $unit, $beds[$index])->isRefused())->toBeFalse()
            ->and(app(CheckInUnit::class)($setup['manager'], $unit->fresh(), withoutCard: true)->isRefused())->toBeFalse();
    }

    foreach (['2026-10-15', '2026-10-16'] as $morning) {
        $this->travelTo(CarbonImmutable::parse($morning, $kinabatangan->settings->time_zone)->setTime(0, 30));
        expect(app(RunNightAudit::class)($kinabatangan, AuditTrigger::Manual, $setup['manager'], true, 'test')->isRefused())->toBeFalse();
    }

    expect(BusinessDate::query()->where('property_id', $kinabatangan->id)->latest('date')->value('date')->toDateString())->toBe('2026-10-16');

    $roomLines = FolioLine::query()->whereIn('folio_id', $seller->folios()->select('id'))->where('idempotency_key', 'like', 'night:%')->sum('amount');

    expect((string) $roomLines)->toBe('980.00');

    foreach ($units as $unit) {
        expect(app(CheckOutUnit::class)($setup['manager'], $unit->fresh(), skipBalanceCheck: true)->isRefused())->toBeFalse();
    }

    expect($seller->units()->pluck('status')->unique()->all())->toBe([UnitStatus::CheckedOut])
        ->and($seller->refresh()->status)->toBe(ReservationStatus::Completed);
});
