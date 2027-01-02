<?php

use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Reservations\BookingResult;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingGuestData;
use App\Enums\PackageStayRole;
use App\Models\Guest;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\UnitNight;
use App\Services\Packages\PackageBookingRefusals;
use App\Services\Packages\ReservationPackageTags;
use App\Services\Packages\TripLodges;
use App\Services\Platform\Impersonation;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TripSetup.php';

test('a trip books a room-rate night at this lodge and a package at the other lodge, each priced on its own plan', function () {
    $setup = tripSetup();

    $result = bookTrip($setup, tripData($setup));

    expect($result->isRefused())->toBeFalse();

    $lead = $result->lead;
    $kinabatangan = $result->stays[0];

    expect($result->seller)->toBeNull()
        ->and($lead->property_id)->toBe($setup['sepilok']->id)
        ->and(stayTotal($lead))->toBe('200.00')
        ->and($kinabatangan->property_id)->toBe($setup['kinabatangan']->id)
        ->and($kinabatangan->units()->sole()->rate_plan_id)->toBe($setup['tk02']->id)
        ->and(stayTotal($kinabatangan))->toBe('1400.00')
        ->and($kinabatangan->notes)->toContain($lead->reference)
        ->and($kinabatangan->remarks()->pluck('body')->all())->toContain('No pork');

    $trip = Trip::query()->sole();
    $links = PackageStay::query()->orderBy('leg_order')->get();

    expect($trip->property_id)->toBe($setup['sepilok']->id)
        ->and($trip->lead_reservation_id)->toBe($lead->id)
        ->and($links->pluck('package_group_id')->unique()->all())->toBe([$trip->id])
        ->and($links->pluck('role')->all())->toBe([PackageStayRole::Stay, PackageStayRole::Stay])
        ->and($links->pluck('selling_reservation_id')->unique()->all())->toBe([$lead->id])
        ->and(Activity::query()->where('event', 'trip.booked')->sole()->subject_id)->toBe($lead->id);
});

test('the stays can go either way round and leave a gap between them', function () {
    $setup = tripSetup();
    $line = fn (string $lodge): PackageLineInputData => new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2);

    $result = bookTrip($setup, tripData($setup, [
        new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse('2026-10-20'), departureDate: CarbonImmutable::parse('2026-10-22'), lines: [$line('kinabatangan')], ratePlanId: $setup['tk02']->id),
        new PackageLegInputData(propertyId: $setup['sepilok']->id, arrivalDate: CarbonImmutable::parse('2026-10-23'), departureDate: CarbonImmutable::parse('2026-10-24'), lines: [$line('sepilok')], ratePlanId: $setup['roomRate']->id),
    ]));

    expect($result->isRefused())->toBeFalse()
        ->and($result->lead->property_id)->toBe($setup['sepilok']->id)
        ->and(Trip::query()->sole()->lead_reservation_id)->toBe($result->lead->id)
        ->and(PackageStay::query()->where('reservation_id', $result->stays[0]->id)->sole()->leg_order)->toBe(1);
});

test('a package with an itinerary at the other lodge keeps its 0.00 partner stay, and this lodge leads the trip', function () {
    $setup = tripSetup();

    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['sepilok'], packageBookingData($setup, [
        'bookingSource' => BookingSourceFactory::directFor($setup['sepilok']->id),
        'guests' => [new NewBookingGuestData(profile: ['full_name' => 'Anna Weber', 'nationality_code' => 'DE'], unitIndex: 0)],
    ]));

    expect($result->isRefused())->toBeFalse()
        ->and($result->lead->property_id)->toBe($setup['sepilok']->id)
        ->and(stayTotal($result->lead))->toBe('0.00')
        ->and($result->seller->property_id)->toBe($setup['kinabatangan']->id)
        ->and(stayTotal($result->seller))->toBe('1400.00')
        ->and($result->lead->notes)->toContain('Tanini Kinabatangan')
        ->and(Trip::query()->sole()->property_id)->toBe($setup['sepilok']->id)
        ->and(PackageStay::query()->where('reservation_id', $result->lead->id)->sole()->role)->toBe(PackageStayRole::Partner);
});

test('a partner lodge booked on its own room rate is charged next to the package price', function () {
    $setup = tripSetup();
    $data = packageBookingData($setup);
    $data->legs[1]->ratePlanId = $setup['roomRate']->id;

    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], $data);

    expect($result->refusal)->toBeNull()
        ->and(stayTotal($result->seller))->toBe('1400.00')
        ->and($result->partners)->toBe([])
        ->and(stayTotal($result->stays[0]))->toBe('400.00')
        ->and($result->stays[0]->units()->sole()->rate_plan_id)->toBe($setup['roomRate']->id);
});

test('a trip is refused, writing nothing, when it cannot be booked as one', function (Closure $change, string $refusal) {
    $setup = tripSetup();
    $data = tripData($setup);
    $change($setup, $data);

    $result = bookTrip($setup, $data);

    expect($result->refusal)->toBe($refusal)
        ->and(Reservation::query()->count())->toBe(0)
        ->and(Trip::query()->count())->toBe(0);
})->with([
    'a complimentary plan as a paid stay' => [fn (array $setup, PackageBookingData $data) => $data->legs[0]->ratePlanId = $setup['partnerPlan']->id, PackageBookingResult::REFUSAL_STAY_PLAN_INVALID],
    'a plan of another lodge' => [fn (array $setup, PackageBookingData $data) => $data->legs[0]->ratePlanId = $setup['tk02']->id, PackageBookingResult::REFUSAL_STAY_PLAN_INVALID],
    'no stay at this lodge' => [fn (array $setup, PackageBookingData $data) => array_shift($data->legs), PackageBookingResult::REFUSAL_TRIP_LODGE_MISSING],
    'a stay with no plan and no package' => [fn (array $setup, PackageBookingData $data) => $data->legs[1]->ratePlanId = null, PackageBookingResult::REFUSAL_RATE_PLAN_REQUIRED],
    'overlapping stays' => [fn (array $setup, PackageBookingData $data) => $data->legs[1]->arrivalDate = CarbonImmutable::parse('2026-10-21'), PackageBookingResult::REFUSAL_LEGS_OVERLAP],
    'lodges of different companies' => [fn (array $setup) => $setup['kinabatangan']->forceFill(['legal_name' => 'Other Sdn. Bhd.'])->save(), PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER],
]);

test('a trip is refused at a lodge the user cannot manage', function () {
    $setup = tripSetup();

    $result = app(CreatePackageBooking::class)($setup['sepilokOwner'], $setup['sepilok'], tripData($setup));

    expect($result->refusal)->toBe(PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED)
        ->and($result->legIndex)->toBe(1)
        ->and(Reservation::query()->count())->toBe(0);
});

test('a View as session for this lodge cannot book a stay at the other lodge', function () {
    $setup = tripSetup();
    $this->actingAs($setup['manager']);
    session([Impersonation::SESSION_KEY => ['support_user_id' => $setup['manager']->id, 'user_id' => $setup['manager']->id, 'property_id' => $setup['sepilok']->id, 'started_at' => now()->toIso8601String()]]);

    $result = bookTrip($setup, tripData($setup));

    expect($result->refusal)->toBe(PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED)
        ->and(Reservation::query()->count())->toBe(0)
        ->and(collect(app(TripLodges::class)->options($setup['manager'], $setup['sepilok']))->pluck('id')->all())->toBe([$setup['sepilok']->id]);
});

test('a refusal at the other lodge rolls back the stay already booked here', function () {
    $setup = tripSetup();
    $data = tripData($setup);
    $data->legs[1]->lines[0]->adults = 2;
    $data->legs[1]->arrivalDate = CarbonImmutable::parse('2026-10-22');
    $data->legs[1]->departureDate = CarbonImmutable::parse('2026-10-25');
    $guests = Guest::query()->count();

    $result = bookTrip($setup, $data);

    expect($result->isRefused())->toBeTrue()
        ->and($result->legIndex)->toBe(1)
        ->and(Reservation::query()->count())->toBe(0)
        ->and(Guest::query()->count())->toBe($guests);
});

test('the reservations list names a trip without a package and lists its other lodge', function () {
    $setup = tripSetup();
    $result = bookTrip($setup, tripData($setup));

    $tags = app(ReservationPackageTags::class)->forReservations(collect([$result->lead, $result->stays[0]]));

    expect($tags[$result->lead->id]->name)->toBe('Trip')
        ->and($tags[$result->lead->id]->detail)->toBe('Also at Tanini Kinabatangan')
        ->and($tags[$result->stays[0]->id]->detail)->toBe('Also at Tanini Sepilok');
});

test('a lodge without company details is not compared, so the trip books', function () {
    $setup = tripSetup();
    $setup['kinabatangan']->forceFill(['legal_name' => null])->save();

    expect(bookTrip($setup, tripData($setup))->isRefused())->toBeFalse();
});

test('a paid stay booked at a changed price shares it over its rooms and logs the reason', function () {
    $setup = tripSetup();
    $line = fn (string $lodge): PackageLineInputData => new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2);
    $legs = fn (?string $reason): array => [
        new PackageLegInputData(propertyId: $setup['sepilok']->id, arrivalDate: CarbonImmutable::parse('2026-10-21'), departureDate: CarbonImmutable::parse('2026-10-22'), lines: [$line('sepilok'), $line('sepilok')], ratePlanId: $setup['roomRate']->id, overrideTotal: '330.01', overrideReason: $reason),
        new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse('2026-10-22'), departureDate: CarbonImmutable::parse('2026-10-24'), lines: [$line('kinabatangan')], ratePlanId: $setup['tk02']->id),
    ];

    $refused = bookTrip($setup, tripData($setup, $legs('  ')));

    expect($refused->refusal)->toBe(BookingResult::REFUSAL_REASON_REQUIRED)
        ->and(app(PackageBookingRefusals::class)->errors($refused))->toHaveKey('legs.0.override_reason')
        ->and(Reservation::query()->count())->toBe(0);

    $result = bookTrip($setup, tripData($setup, $legs('Repeat guest rate')));
    $lead = $result->lead;

    expect($result->isRefused())->toBeFalse()
        ->and(stayTotal($lead))->toBe('330.01')
        ->and(UnitNight::query()->whereIn('reservation_unit_id', $lead->units()->pluck('id'))->orderBy('amount')->pluck('amount')->map(fn ($amount): string => (string) $amount)->all())->toBe(['165.00', '165.01'])
        ->and(stayTotal($result->stays[0]))->toBe('1400.00')
        ->and(Activity::query()->where('event', 'trip.booked')->sole()->properties['changed_stays'])->toBe([['reservation_id' => $lead->id, 'total' => '330.01', 'reason' => 'Repeat guest rate']]);
});
