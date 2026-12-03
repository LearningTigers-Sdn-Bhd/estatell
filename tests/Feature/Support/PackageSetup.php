<?php

use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingGuestData;
use App\Enums\DefaultRoleEnum;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\Guest;
use App\Models\PackagePrice;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Models\RoomRevenuePolicy;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;

require_once __DIR__.'/GroupSetup.php';

/**
 * Kinabatangan sells a 4-night package at 700.00 a guest. Its itinerary is a city hotel night, 2 nights at Sepilok on
 * Sepilok's complimentary "Package stay" plan, then 2 nights at Kinabatangan. The Sepilok manager also manages
 * Kinabatangan.
 *
 * @return array<string, mixed>
 */
function packageBookingSetup(): array
{
    $setup = liveGroupSetup();
    $kinabatangan = $setup['kinabatangan'];
    $sepilok = $setup['sepilok'];
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);

    $plan = RatePlan::factory()->for($kinabatangan)->package(nights: 4)->create(['name' => '5D4N Wildlife']);
    $plan->roomTypes()->attach($setup['roomTypes']['kinabatangan']);
    PackagePrice::factory()->for($plan)->create(['room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '700.00']);
    $partnerPlan = RatePlan::factory()->for($sepilok)->create(['name' => 'Package stay', 'is_complimentary' => true]);
    $partnerPlan->roomTypes()->attach($setup['roomTypes']['sepilok']);

    RatePlanPackageLeg::factory()->for($plan)->thirdParty()->create(['leg_order' => 1, 'default_nights' => 1]);
    RatePlanPackageLeg::factory()->for($plan)->create(['leg_order' => 2, 'leg_property_id' => $sepilok->id, 'partner_rate_plan_id' => $partnerPlan->id]);
    RatePlanPackageLeg::factory()->for($plan)->create(['leg_order' => 3]);
    BookingSourceFactory::directFor($sepilok->id);
    RoomRevenuePolicy::factory()->for($sepilok)->fixed('75.00')->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::WholeStay)->create();

    return [
        ...$setup,
        'plan' => $plan,
        'partnerPlan' => $partnerPlan,
        'guest' => Guest::factory()->create(['property_id' => $kinabatangan->id, 'full_name' => 'Anna Weber', 'nationality_code' => 'DE']),
    ];
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides
 */
function packageBookingData(array $setup, array $overrides = [], ?array $legs = null): PackageBookingData
{
    $line = fn (string $lodge): PackageLineInputData => new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2);

    return new PackageBookingData(...[
        'ratePlanId' => $setup['plan']->id,
        'bookingSource' => BookingSourceFactory::directFor($setup['kinabatangan']->id),
        'legs' => $legs ?? [
            new PackageLegInputData(propertyId: null, arrivalDate: CarbonImmutable::parse('2026-10-20'), departureDate: CarbonImmutable::parse('2026-10-21'), hotelName: 'Hotel Sixty3', confirmationNumber: 'H63-889'),
            new PackageLegInputData(propertyId: $setup['sepilok']->id, arrivalDate: CarbonImmutable::parse('2026-10-21'), departureDate: CarbonImmutable::parse('2026-10-23'), lines: [$line('sepilok')]),
            new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse('2026-10-23'), departureDate: CarbonImmutable::parse('2026-10-25'), lines: [$line('kinabatangan')]),
        ],
        'guests' => [new NewBookingGuestData(guestId: $setup['guest']->id, unitIndex: 0)],
        'remarks' => ['dietary' => 'No pork'],
        ...$overrides,
    ]);
}
