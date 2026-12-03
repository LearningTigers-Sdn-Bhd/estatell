<?php

use App\Actions\Facilities\BookTour;
use App\Actions\Facilities\FacilityBookingResult;
use App\Actions\Facilities\PostFacilityBooking;
use App\Data\Facilities\TourInputData;
use App\Enums\AgeBandPricing;
use App\Enums\CompanyAccess;
use App\Enums\FolioType;
use App\Models\BusinessDate;
use App\Models\Company;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PackagePrice;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RatePlanChildPrice;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/EventSetup.php';

/**
 * TK07 river day trip on a river boat of 10 places, 16:00–19:00: adults 398 (2 pax) / 344 (3–5), children 318 / 275,
 * infants free, single supplement 288.
 *
 * @return array<string, mixed>
 */
function tourSetup(): array
{
    $setup = eventSetup();
    $property = $setup['property'];
    $boat = Facility::factory()->for($property)->create(['name' => 'River boat', 'capacity' => 10]);
    $plan = RatePlan::factory()->for($property)->package(nights: 0)->create(['name' => 'TK07 Kinabatangan River Day Trip', 'single_supplement' => '288.00', 'tour_facility_id' => $boat->id]);
    $infant = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    $child = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->for($plan)->for($infant, 'ageGroup')->create(['pricing' => AgeBandPricing::Free, 'value' => null]);
    RatePlanChildPrice::factory()->for($plan)->for($child, 'ageGroup')->create(['pricing' => AgeBandPricing::Fixed, 'value' => '318.00']);

    foreach ([[null, 2, '398.00', '318.00'], [3, 5, '344.00', '275.00']] as [$min, $max, $adult, $childAmount]) {
        PackagePrice::factory()->for($plan)->create(['room_type_id' => null, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-12-31', 'min_pax' => $min, 'max_pax' => $max, 'amount' => $adult])
            ->childAmounts()->create(['property_age_group_id' => $child->id, 'amount' => $childAmount]);
    }

    [$event, $folio] = makeEvent($property, $setup['owner']);

    return [...$setup, 'boat' => $boat, 'plan' => $plan, 'event' => $event, 'folio' => $folio];
}

function tourInput(array $setup, array $overrides = []): TourInputData
{
    return new TourInputData(...['ratePlanId' => $setup['plan']->id, 'tourDate' => '2026-10-20', 'startsAt' => '16:00', 'endsAt' => '19:00', 'adults' => 2, 'childAges' => [8, 2], ...$overrides]);
}

test('a tour on a non-room reservation is priced from its sheet and takes a place for every guest', function () {
    $setup = tourSetup();

    $result = app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup));

    $booking = FacilityBooking::query()->sole();

    expect($result->isRefused())->toBeFalse()
        ->and($booking->facility_id)->toBe($setup['boat']->id)
        ->and($booking->tour_rate_plan_id)->toBe($setup['plan']->id)
        ->and($booking->quantity)->toBe(4)
        ->and($booking->tour_adults)->toBe(2)
        ->and($booking->childAges()->pluck('age')->all())->toBe([2, 8])
        ->and($booking->unit_amount)->toBe('963.00');
});

test('posting a tour charges its price once, with the tour and its party on the line', function () {
    $setup = tourSetup();
    app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup));
    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => '2026-10-20']);

    $posted = app(PostFacilityBooking::class)($setup['owner'], FacilityBooking::query()->sole());

    $line = FolioLine::query()->whereNull('parent_line_id')->sole();

    expect($posted->isRefused())->toBeFalse()
        ->and($line->amount)->toBe('963.00')
        ->and($line->quantity)->toBe(1)
        ->and($line->description)->toBe('TK07 Kinabatangan River Day Trip · 16:00–19:00 · 2 adults, 2 children');
});

test('a full boat refuses the tour', function () {
    $setup = tourSetup();
    $setup['boat']->update(['capacity' => 5]);
    expect(app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup))->isRefused())->toBeFalse();

    expect(app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup, ['adults' => 2, 'childAges' => []]))->refusal)->toBe(FacilityBookingResult::REFUSAL_FULL);
});

test('a tour is refused with no facility, no price, an agent package for another payer, or a changed price with no reason', function (string $case, string $refusal) {
    $setup = tourSetup();
    $input = tourInput($setup);

    match ($case) {
        'no facility' => $setup['plan']->forceFill(['tour_facility_id' => null])->save(),
        'no price' => $input = tourInput($setup, ['adults' => 9, 'childAges' => []]),
        'agent package' => $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save(),
        'no reason' => $input = tourInput($setup, ['overrideTotal' => '900.00']),
        'not a day package' => $setup['plan']->forceFill(['fixed_nights' => 1, 'tour_facility_id' => null])->save(),
    };

    expect(app(BookTour::class)->forEvent($setup['owner'], $setup['event'], $input)->refusal)->toBe($refusal)
        ->and(FacilityBooking::query()->exists())->toBeFalse();
})->with([
    ['no facility', FacilityBookingResult::REFUSAL_TOUR_FACILITY_MISSING],
    ['no price', FacilityBookingResult::REFUSAL_TOUR_PRICE_MISSING],
    ['agent package', FacilityBookingResult::REFUSAL_TOUR_NOT_FOR_COMPANY],
    ['no reason', FacilityBookingResult::REFUSAL_TOUR_REASON_REQUIRED],
    ['not a day package', FacilityBookingResult::REFUSAL_TOUR_NOT_FOUND],
]);

test('an agent package books for the agent, and a changed price is logged with its reason', function () {
    $setup = tourSetup();
    $agent = Company::factory()->for($setup['property'])->create();
    $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save();
    $setup['plan']->companies()->attach($agent, ['at_desk' => true, 'in_portal' => false]);
    $setup['event']->forceFill(['payer_guest_id' => null, 'payer_company_id' => $agent->id])->save();

    $result = app(BookTour::class)->forEvent($setup['owner'], $setup['event']->refresh(), tourInput($setup, ['overrideTotal' => '900.00', 'overrideReason' => 'Agent group rate']));

    expect($result->isRefused())->toBeFalse()
        ->and(FacilityBooking::query()->sole()->unit_amount)->toBe('900.00')
        ->and(Activity::query()->where('event', 'facility_bookings.tour_price_changed')->sole()->properties['reason'])->toBe('Agent group rate');
});

test('the Book tour Sheet quotes the tour and books it on the event', function () {
    $setup = tourSetup();
    $code = $setup['property']->code;

    $this->actingAs($setup['owner'])
        ->postJson(route('tours.quote', $code), ['rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-20', 'adults' => 1, 'child_ages' => [6]])
        ->assertOk()
        ->assertJson(['total' => '716.00', 'payingPax' => 2, 'rooms' => [['parts' => [['label' => 'Adult', 'amount' => '398.00'], ['label' => 'Child', 'amount' => '318.00']]]]]);

    $this->actingAs($setup['owner'])
        ->post(route('tours.store', $code), ['event_id' => $setup['event']->id, 'rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-20', 'starts_at' => '16:00', 'ends_at' => '19:00', 'adults' => 2, 'child_ages' => []])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'TK07 Kinabatangan River Day Trip booked.');

    $this->actingAs($setup['owner'])
        ->post(route('tours.store', $code), ['event_id' => $setup['event']->id, 'rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-20', 'starts_at' => '16:00', 'ends_at' => '19:00', 'adults' => 9])
        ->assertSessionHasErrors(['adults' => 'TK07 Kinabatangan River Day Trip has no price for this date or party.']);
});

test('a staying guest books a tour on their reservation, charged to the folio picked, and the Activities tab offers it', function () {
    $setup = tourSetup();
    $reservation = Reservation::factory()->create(['property_id' => $setup['property']->id]);
    ReservationUnit::factory()->for($reservation)->create(['arrival_date' => '2026-10-19', 'departure_date' => '2026-10-21']);
    $master = Folio::factory()->create(['property_id' => $setup['property']->id, 'reservation_id' => $reservation->id, 'type' => FolioType::Master]);

    $result = app(BookTour::class)->forReservation($setup['owner'], $reservation, tourInput($setup, ['chargeTo' => 'f'.$master->id, 'childAges' => []]));

    expect($result->isRefused())->toBeFalse()
        ->and(FacilityBooking::query()->sole()->only(['reservation_id', 'folio_id', 'unit_amount', 'quantity']))->toBe(['reservation_id' => $reservation->id, 'folio_id' => $master->id, 'unit_amount' => '796.00', 'quantity' => 2]);

    $this->actingAs($setup['owner'])
        ->get(route('reservations.facilities', [$setup['property']->code, $reservation]))
        ->assertInertia(fn ($page) => $page->where('tours.0.id', $setup['plan']->id)
            ->where('tours.0.facilityName', 'River boat')
            ->where('facilityBookings.0.tourName', 'TK07 Kinabatangan River Day Trip')
            ->where('facilityBookings.0.amount', '796.00')
            ->where('facilityBookings.0.canEdit', false));
});
