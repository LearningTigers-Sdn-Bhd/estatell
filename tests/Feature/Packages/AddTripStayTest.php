<?php

use App\Actions\Packages\AddTripStay;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Reservations\CreateBooking;
use App\Data\Packages\AddTripStayData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Enums\PackageStayRole;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\Trip;
use App\Services\Packages\ReservationPackage;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TripSetup.php';

/**
 * @param  array<string, mixed>  $setup
 */
function addStay(array $setup, Reservation $reservation, string $lodge, int $planId, string $arrival, string $departure, ?string $actor = 'manager'): PackageBookingResult
{
    return app(AddTripStay::class)($setup[$actor], $setup['sepilok'], $reservation, new AddTripStayData(
        propertyId: $setup[$lodge]->id,
        ratePlanId: $planId,
        roomTypeId: $setup['roomTypes'][$lodge]->id,
        arrivalDate: CarbonImmutable::parse($arrival),
        departureDate: CarbonImmutable::parse($departure),
    ));
}

/**
 * A plain Sepilok booking in no trip: 21 to 22 Oct on the room rate, 2 adults.
 *
 * @param  array<string, mixed>  $setup
 */
function plainSepilokBooking(array $setup): Reservation
{
    return app(CreateBooking::class)($setup['manager'], $setup['sepilok'], new NewBookingData(
        bookingSource: BookingSourceFactory::directFor($setup['sepilok']->id),
        units: [new NewUnitData(roomTypeId: $setup['roomTypes']['sepilok']->id, ratePlanId: $setup['roomRate']->id, arrivalDate: CarbonImmutable::parse('2026-10-21'), departureDate: CarbonImmutable::parse('2026-10-22'), adults: 2)],
        guests: [new NewBookingGuestData(profile: ['full_name' => 'Anna Weber', 'nationality_code' => 'DE'], unitIndex: 0)],
    ))->reservation;
}

test('a stay added after the last stay books at the other lodge on its own plan, with the same guests', function () {
    $setup = tripSetup();
    $lead = bookTrip($setup, tripData($setup))->lead;

    $result = addStay($setup, $lead, 'kinabatangan', $setup['tk02']->id, '2026-10-24', '2026-10-26');

    $stay = $result->stays[0];
    expect($result->isRefused())->toBeFalse()
        ->and($stay->property_id)->toBe($setup['kinabatangan']->id)
        ->and(stayTotal($stay))->toBe('1400.00')
        ->and($stay->booker->full_name)->toBe('Anna Weber')
        ->and($stay->notes)->toContain($lead->reference)
        ->and($stay->packageStay->role)->toBe(PackageStayRole::Stay)
        ->and($stay->packageStay->package_group_id)->toBe($lead->packageStay->package_group_id)
        ->and(Trip::query()->count())->toBe(1)
        ->and(Activity::query()->where('event', 'trip.stay_added')->where('subject_id', $lead->id)->exists())->toBeTrue();
});

test('a stay can go before the first stay, and the Trip card lists the stays by date', function () {
    $setup = tripSetup();
    $lead = bookTrip($setup, tripData($setup))->lead;

    $result = addStay($setup, $lead, 'sepilok', $setup['roomRate']->id, '2026-10-20', '2026-10-21');

    $card = app(ReservationPackage::class)->for($setup['manager'], $lead->fresh());
    expect($result->isRefused())->toBeFalse()
        ->and(array_map(fn ($stay): string => (string) $stay->arrival, $card->stays))->toBe(['2026-10-20', '2026-10-21', '2026-10-22']);
});

test('a booking in no trip becomes the lead of a new trip with this lodge as the trip lodge', function () {
    $setup = tripSetup();
    $booking = plainSepilokBooking($setup);

    $result = addStay($setup, $booking, 'kinabatangan', $setup['tk02']->id, '2026-10-22', '2026-10-24');

    $trip = Trip::query()->sole();
    expect($result->isRefused())->toBeFalse()
        ->and($trip->property_id)->toBe($setup['sepilok']->id)
        ->and($trip->lead_reservation_id)->toBe($booking->id)
        ->and(PackageStay::query()->where('package_group_id', $trip->id)->pluck('reservation_id')->sort()->values()->all())->toBe(collect([$booking->id, $result->stays[0]->id])->sort()->values()->all());
});

test('adding a stay is refused, writing nothing, when it cannot join the trip', function (Closure $change, string $refusal) {
    $setup = tripSetup();
    $lead = bookTrip($setup, tripData($setup))->lead;
    $before = Reservation::query()->count();

    $result = $change($setup, $lead);

    expect($result->refusal)->toBe($refusal)
        ->and(Reservation::query()->count())->toBe($before)
        ->and(PackageStay::query()->count())->toBe(2);
})->with([
    'overlapping a stay' => [fn (array $setup, Reservation $lead) => addStay($setup, $lead, 'kinabatangan', $setup['tk02']->id, '2026-10-23', '2026-10-25'), PackageBookingResult::REFUSAL_LEGS_OVERLAP],
    'a complimentary plan' => [fn (array $setup, Reservation $lead) => addStay($setup, $lead, 'sepilok', $setup['partnerPlan']->id, '2026-10-24', '2026-10-25'), PackageBookingResult::REFUSAL_STAY_PLAN_INVALID],
    'another company' => [function (array $setup, Reservation $lead) {
        $setup['kinabatangan']->forceFill(['legal_name' => 'Another Sdn. Bhd.'])->save();

        return addStay($setup, $lead, 'kinabatangan', $setup['tk02']->id, '2026-10-24', '2026-10-26');
    }, PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER],
    'a lodge the user cannot manage' => [fn (array $setup, Reservation $lead) => addStay($setup, $lead, 'kinabatangan', $setup['tk02']->id, '2026-10-24', '2026-10-26', 'sepilokOwner'), PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED],
]);

test('the reservation page adds a stay and shows a refusal on the dialog', function () {
    $setup = tripSetup();
    $lead = bookTrip($setup, tripData($setup))->lead;
    $url = route('reservations.trip.stays.store', ['property' => $setup['sepilok']->code, 'reservation' => $lead->id]);
    $payload = ['property_id' => $setup['kinabatangan']->id, 'rate_plan_id' => $setup['tk02']->id, 'room_type_id' => $setup['roomTypes']['kinabatangan']->id];

    $this->actingAs($setup['manager'])
        ->post($url, [...$payload, 'arrival_date' => '2026-10-23', 'departure_date' => '2026-10-25'])
        ->assertSessionHasErrors('form');

    $this->actingAs($setup['manager'])
        ->post($url, [...$payload, 'arrival_date' => '2026-10-24', 'departure_date' => '2026-10-26'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(PackageStay::query()->count())->toBe(3);
});
