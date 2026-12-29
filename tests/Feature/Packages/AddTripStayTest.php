<?php

use App\Actions\Guests\MergeGuests;
use App\Actions\Packages\AddTripStay;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Reservations\CreateBooking;
use App\Data\Packages\AddTripStayData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Enums\PackageStayRole;
use App\Enums\SellUnit;
use App\Models\Bed;
use App\Models\Guest;
use App\Models\PackageStay;
use App\Models\Rate;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Trip;
use App\Services\Packages\AddTripStayOptions;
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

test('a family booked in dorm beds is one party: a room type sold by the room gets one room for all of them', function () {
    $setup = tripSetup();
    $sepilok = $setup['sepilok'];
    $dorm = RoomType::factory()->for($sepilok)->create(['sell_unit' => SellUnit::Bed, 'max_children' => 1]);
    Bed::factory()->count(4)->create(['room_id' => Room::factory()->for($sepilok)->create(['room_type_id' => $dorm->id])->id]);
    $setup['roomRate']->roomTypes()->attach($dorm);
    foreach (['2026-10-21', '2026-10-23'] as $date) {
        Rate::factory()->create(['rate_plan_id' => $setup['roomRate']->id, 'room_type_id' => $dorm->id, 'date' => $date, 'amount' => '80.00']);
    }

    $setup['roomTypes']['sepilok']->forceFill(['max_children' => 2])->save();
    $bed = fn (int $adults, array $childAges = []): NewUnitData => new NewUnitData(roomTypeId: $dorm->id, ratePlanId: $setup['roomRate']->id, arrivalDate: CarbonImmutable::parse('2026-10-21'), departureDate: CarbonImmutable::parse('2026-10-22'), adults: $adults, childAges: $childAges);
    $beds = app(CreateBooking::class)($setup['manager'], $sepilok, new NewBookingData(
        bookingSource: BookingSourceFactory::directFor($sepilok->id),
        units: [$bed(1), $bed(1), $bed(0, [8])],
        guests: [new NewBookingGuestData(profile: ['full_name' => 'Anna Weber', 'nationality_code' => 'DE'], unitIndex: 0)],
    ))->reservation;

    $options = app(AddTripStayOptions::class)->for($setup['manager'], $sepilok, $beds);
    $result = addStay($setup, $beds, 'sepilok', $setup['roomRate']->id, '2026-10-22', '2026-10-23');

    expect($options->rooms)->toBe([['adults' => 2, 'childAges' => [8]]])
        ->and($result->isRefused())->toBeFalse()
        ->and($result->stays[0]->units()->get()->map(fn ($unit) => [$unit->adults, $unit->children])->all())->toBe([[2, 1]]);

    $dormAgain = app(AddTripStay::class)($setup['manager'], $sepilok, $beds->fresh(), new AddTripStayData(
        propertyId: $sepilok->id,
        ratePlanId: $setup['roomRate']->id,
        roomTypeId: $dorm->id,
        arrivalDate: CarbonImmutable::parse('2026-10-23'),
        departureDate: CarbonImmutable::parse('2026-10-24'),
    ));

    expect($dormAgain->isRefused())->toBeFalse()
        ->and($dormAgain->stays[0]->units()->orderBy('id')->get()->map(fn ($unit) => [$unit->adults, $unit->children])->all())->toBe([[1, 0], [1, 0], [0, 1]]);
});

test('adding a stay is refused, writing nothing, when the party does not fit one room of the picked room type', function () {
    $setup = tripSetup();
    $lead = bookTrip($setup, tripData($setup))->lead;
    $setup['roomTypes']['kinabatangan']->forceFill(['max_adults' => 1])->save();
    $before = Reservation::query()->count();

    $result = addStay($setup, $lead, 'kinabatangan', $setup['tk02']->id, '2026-10-24', '2026-10-26');

    expect($result->refusal)->toBe(PackageBookingResult::REFUSAL_ROOM_TOO_SMALL)
        ->and(Reservation::query()->count())->toBe($before);
});

test('a trip that returns to a lodge uses the guests it already has there', function () {
    $setup = tripSetup();
    $trip = bookTrip($setup, tripData($setup));
    $guests = Guest::query()->count();

    $back = addStay($setup, $trip->lead, 'sepilok', $setup['roomRate']->id, '2026-10-20', '2026-10-21')->stays[0];
    $again = addStay($setup, $trip->lead, 'kinabatangan', $setup['tk02']->id, '2026-10-24', '2026-10-26')->stays[0];

    expect($back->booker_guest_id)->toBe($trip->lead->booker_guest_id)
        ->and($again->booker_guest_id)->toBe($trip->stays[0]->booker_guest_id)
        ->and($again->units()->sole()->guests()->pluck('guest_id')->all())->toBe([$again->booker_guest_id])
        ->and(Guest::query()->count())->toBe($guests);
});

test('two guests of a room who were merged at the other lodge stay there as one guest', function () {
    $setup = tripSetup();
    $data = tripData($setup);
    $data->guests[] = new NewBookingGuestData(profile: ['full_name' => 'Ana Weber'], unitIndex: 0);
    $trip = bookTrip($setup, $data);
    [$anna, $ana] = $trip->stays[0]->units()->sole()->guests()->orderBy('id')->get()->map(fn ($unitGuest): Guest => $unitGuest->guest)->all();
    app(MergeGuests::class)($setup['manager'], $anna, $ana);

    $result = addStay($setup, $trip->lead, 'kinabatangan', $setup['tk02']->id, '2026-10-24', '2026-10-26');

    expect($result->isRefused())->toBeFalse()
        ->and($result->stays[0]->units()->sole()->guests()->pluck('guest_id')->all())->toBe([$anna->id]);
});
