<?php

use App\Actions\Facilities\PostFacilityCharges;
use App\Enums\DefaultRoleEnum;
use App\Enums\FacilityBookingStatus;
use App\Features\Facilities;
use App\Models\BusinessDate;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilitySession;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\PackagePrice;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\RatePlanActivity;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * An owner, a property with Facilities on, a 2-night package for 20 to 22 Oct at 500.00 a guest, and a river safari
 * (20 places, 16:00 to 18:00, 80.00 a person) that the package suggests on day 2.
 *
 * @return array<string, mixed>
 */
function packageActivitySetup(bool $facilities = true): array
{
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $property = $user->property;
    PropertySetting::factory()->for($property)->create();

    if ($facilities) {
        Feature::for($property)->activate(Facilities::class);
    }

    $roomType = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->count(2)->create(['room_type_id' => $roomType->id]);
    $plan = RatePlan::factory()->for($property)->package(nights: 2)->create();
    $plan->roomTypes()->attach($roomType);
    PackagePrice::factory()->for($plan)->create(['room_type_id' => $roomType->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '500.00']);
    $safari = Facility::factory()->byPerson()->create(['property_id' => $property->id, 'name' => 'River safari']);
    $safari->chargeItem->update(['default_amount' => '80.00']);
    FacilitySession::factory()->create(['facility_id' => $safari->id, 'starts_at' => '16:00', 'ends_at' => '18:00']);
    RatePlanActivity::factory()->for($plan)->create(['facility_id' => $safari->id, 'day_offset' => 1]);

    return [
        'user' => $user,
        'property' => $property,
        'plan' => $plan,
        'safari' => $safari,
        'guest' => Guest::factory()->create(['property_id' => $property->id]),
        'line' => ['room_type_id' => $roomType->id, 'rate_plan_id' => $plan->id, 'adults' => 2, 'child_ages' => []],
    ];
}

/**
 * @param  array<string, mixed>  $setup
 * @param  list<array<string, mixed>>  $activities
 * @return array<string, mixed>
 */
function packageActivityBody(array $setup, array $activities): array
{
    return [
        'booking_source_id' => BookingSourceFactory::directFor($setup['property']->id)->id,
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'guests' => [['guest_id' => $setup['guest']->id]],
        'billing_mode' => 'master_pays',
        'lines' => [$setup['line']],
        'activities' => $activities,
    ];
}

/** @return array<string, mixed> */
function safariPick(Facility $safari, array $overrides = []): array
{
    return ['facility_id' => $safari->id, 'booking_date' => '2026-10-21', 'starts_at' => '16:00', 'ends_at' => '18:00', 'quantity' => 2, ...$overrides];
}

test('a ticked package activity is booked In package with no price, and is logged', function () {
    $setup = packageActivitySetup();

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), packageActivityBody($setup, [safariPick($setup['safari'])]))
        ->assertSessionHasNoErrors();

    $reservation = Reservation::query()->sole();
    $booking = FacilityBooking::query()->sole();

    expect($booking->reservation_id)->toBe($reservation->id)
        ->and($booking->included_in_package)->toBeTrue()
        ->and($booking->unit_amount)->toBeNull()
        ->and($booking->quantity)->toBe(2)
        ->and($booking->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and($booking->booking_date->toDateString())->toBe('2026-10-21')
        ->and(Activity::query()->where('event', 'facility_bookings.booked')->sole()->properties['included_in_package'])->toBeTrue();
});

test('an In package booking never posts a charge at night audit', function () {
    $setup = packageActivitySetup();
    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), packageActivityBody($setup, [safariPick($setup['safari'])]))
        ->assertSessionHasNoErrors();
    BusinessDate::factory()->for($setup['property'])->create(['date' => '2026-10-21']);

    $results = app(PostFacilityCharges::class)($setup['property'], CarbonImmutable::parse('2026-10-21'));

    expect($results)->toBe([])
        ->and(FolioLine::query()->where('idempotency_key', 'like', 'facility:%')->exists())->toBeFalse();
});

test('no activities are booked when none are ticked', function () {
    $setup = packageActivitySetup();

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), packageActivityBody($setup, []))
        ->assertSessionHasNoErrors();

    expect(Reservation::query()->count())->toBe(1)
        ->and(FacilityBooking::query()->exists())->toBeFalse();
});

test('a pick the package does not suggest or a date outside the stay refuses the whole booking on that row', function (string $case) {
    $setup = packageActivitySetup();
    $other = Facility::factory()->byPerson()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']);
    $pick = $case === 'not suggested'
        ? safariPick($other, ['starts_at' => '20:00', 'ends_at' => '22:00'])
        : safariPick($setup['safari'], ['booking_date' => '2026-10-23']);

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), packageActivityBody($setup, [safariPick($setup['safari']), $pick]))
        ->assertSessionHasErrors('activities.1');

    expect(Reservation::query()->exists())->toBeFalse()
        ->and(FacilityBooking::query()->exists())->toBeFalse();
})->with(['not suggested', 'outside the stay']);

test('a full session refuses the whole booking on that row and books nothing', function () {
    $setup = packageActivitySetup();
    $setup['safari']->update(['capacity' => 3]);

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), packageActivityBody($setup, [safariPick($setup['safari'], ['quantity' => 4])]))
        ->assertSessionHasErrors(['activities.0' => 'River safari is fully booked at that time.']);

    expect(Reservation::query()->exists())->toBeFalse()
        ->and(FacilityBooking::query()->exists())->toBeFalse();
});

test('with the facilities feature off a pick refuses the booking', function () {
    $setup = packageActivitySetup(facilities: false);

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), packageActivityBody($setup, [safariPick($setup['safari'])]))
        ->assertSessionHasErrors('activities.0');

    expect(Reservation::query()->exists())->toBeFalse();
});

test('editing an In package booking keeps it without a price', function () {
    $setup = packageActivitySetup();
    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), packageActivityBody($setup, [safariPick($setup['safari'])]))
        ->assertSessionHasNoErrors();
    $booking = FacilityBooking::query()->sole();

    $this->actingAs($setup['user'])->put(route('facility-bookings.update', [$setup['property']->code, $booking]), [
        'booking_date' => '2026-10-21',
        'starts_at' => '16:00',
        'ends_at' => '18:00',
        'quantity' => 3,
        'unit_amount' => null,
        'notes' => 'Window seats',
    ])->assertSessionHasNoErrors();

    expect($booking->refresh()->unit_amount)->toBeNull()
        ->and($booking->included_in_package)->toBeTrue()
        ->and($booking->quantity)->toBe(3);
});

test('the booking form sends the suggested activities of active packages, and none with the feature off', function () {
    $setup = packageActivitySetup();
    $archived = RatePlan::factory()->for($setup['property'])->package()->create(['archived_at' => now()]);
    RatePlanActivity::factory()->for($archived)->create(['facility_id' => $setup['safari']->id]);

    $this->actingAs($setup['user'])->get(route('reservations.new', $setup['property']->code))
        ->assertInertia(fn (Assert $page) => $page
            ->has('packageActivities', 1)
            ->where('packageActivities.0.ratePlanId', $setup['plan']->id)
            ->where('packageActivities.0.facilityName', 'River safari')
            ->where('packageActivities.0.dayOffset', 1)
            ->where('packageActivities.0.perPerson', true)
            ->where('packageActivities.0.sessions.0.startsAt', '16:00'));

    Feature::for($setup['property'])->deactivate(Facilities::class);

    $this->actingAs($setup['user'])->get(route('reservations.new', $setup['property']->code))
        ->assertInertia(fn (Assert $page) => $page->has('packageActivities', 0));
});
