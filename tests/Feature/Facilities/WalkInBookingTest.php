<?php

use App\Enums\EventStatus;
use App\Enums\FacilityBookingStatus;
use App\Enums\FolioType;
use App\Enums\PermissionEnum;
use App\Features\Facilities;
use App\Models\Event;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilitySession;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/EventSetup.php';

/**
 * A River Safari of 12 people a session, 06:00–08:00, at the factory's 1,500.00 a person.
 */
function walkInSafari(Property $property): Facility
{
    $safari = Facility::factory()->byPerson()->activity()->create(['property_id' => $property->id, 'name' => 'River Safari', 'capacity' => 12]);
    FacilitySession::factory()->create(['property_id' => $property->id, 'facility_id' => $safari->id, 'starts_at' => '06:00', 'ends_at' => '08:00']);

    return $safari;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function walkInPayload(Facility $facility, array $overrides = []): array
{
    return [
        'guest' => ['full_name' => 'Tan Mei Ling', 'phone' => '012-345 6789'],
        'facility_id' => $facility->id,
        'booking_date' => '2026-10-20',
        'starts_at' => '06:00',
        'ends_at' => '08:00',
        'quantity' => 3,
        'children' => 1,
        ...$overrides,
    ];
}

test('a walk-in booking makes a guest, a Confirmed non-room reservation on the date with its folio, and the booking', function () {
    ['property' => $property, 'owner' => $owner] = eventSetup();
    $safari = walkInSafari($property);

    $this->actingAs($owner)
        ->from(route('activities.index', $property->code))
        ->post(route('facility-bookings.walk-in', $property->code), walkInPayload($safari))
        ->assertRedirect(route('activities.index', $property->code))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Booked for Tan Mei Ling. Non-room reservation '.Event::query()->value('number').'.');

    $event = Event::query()->sole();
    $guest = Guest::query()->where('property_id', $property->id)->sole();
    $booking = FacilityBooking::query()->sole();

    expect($event->name)->toBe('Tan Mei Ling')
        ->and($event->status)->toBe(EventStatus::Confirmed)
        ->and($event->starts_on->toDateString())->toBe('2026-10-20')
        ->and($event->ends_on->toDateString())->toBe('2026-10-20')
        ->and($event->payer_guest_id)->toBe($guest->id)
        ->and($guest->full_name)->toBe('Tan Mei Ling')
        ->and($guest->phone)->toBe('+60123456789')
        ->and($booking->event_id)->toBe($event->id)
        ->and($booking->reservation_id)->toBeNull()
        ->and($booking->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and($booking->quantity)->toBe(3)
        ->and($booking->children)->toBe(1)
        ->and($booking->unit_amount)->toBe('1500.00')
        ->and($booking->folio_id)->toBe(Folio::query()->where('event_id', $event->id)->where('type', FolioType::Event)->sole()->id);
});

test('a refused walk-in booking keeps nothing: no guest, no non-room reservation, no number used', function () {
    ['property' => $property, 'owner' => $owner] = eventSetup();
    $safari = walkInSafari($property);

    $this->actingAs($owner)
        ->post(route('facility-bookings.walk-in', $property->code), walkInPayload($safari, ['quantity' => 13, 'children' => 0]))
        ->assertSessionHasErrors(['starts_at' => 'River Safari is fully booked at that time.']);

    $this->actingAs($owner)
        ->post(route('facility-bookings.walk-in', $property->code), walkInPayload($safari, ['guest' => ['full_name' => '']]))
        ->assertSessionHasErrors(['guest.full_name' => 'Enter the guest\'s name.']);

    expect(Event::query()->count())->toBe(0)
        ->and(Guest::query()->where('property_id', $property->id)->count())->toBe(0)
        ->and(FacilityBooking::query()->count())->toBe(0);
});

test('the Book Sheet quotes a walk-in booking without saving anything', function () {
    ['property' => $property, 'owner' => $owner] = eventSetup();
    $safari = walkInSafari($property);
    $quote = fn (int $quantity) => $this->actingAs($owner)->postJson(route('facility-bookings.quote', $property->code), [
        'walk_in' => 1, 'facility_id' => $safari->id, 'booking_date' => '2026-10-20', 'starts_at' => '06:00', 'ends_at' => '08:00', 'quantity' => $quantity,
    ]);

    $quote(2)->assertOk()->assertJsonPath('amount', '3000.00')->assertJsonPath('refusal', null);
    $quote(13)->assertJsonPath('refusal', 'River Safari is fully booked at that time.');

    expect(Event::query()->count())->toBe(0);
});

test('a walk-in booking needs facilities.book, events.manage and guests.manage, the feature and a facility of the property', function () {
    ['property' => $property, 'owner' => $owner] = eventSetup();
    $safari = walkInSafari($property);
    $book = fn (User $user, array $payload = []) => $this->actingAs($user)->post(route('facility-bookings.walk-in', $property->code), walkInPayload($safari, $payload));

    foreach ([
        [PermissionEnum::FacilitiesBook, PermissionEnum::EventsManage],
        [PermissionEnum::FacilitiesBook, PermissionEnum::GuestsManage],
        [PermissionEnum::EventsManage, PermissionEnum::GuestsManage],
    ] as $permissions) {
        $book(User::factory()->for($property)->withPermissions($permissions)->create())->assertForbidden();
    }

    $this->actingAs(User::factory()->for($property)->withPermissions([PermissionEnum::FacilitiesBook, PermissionEnum::EventsManage])->create())
        ->getJson(route('facility-bookings.owners.walk-in', $property->code))
        ->assertForbidden();
    $this->actingAs($owner)->getJson(route('facility-bookings.owners.walk-in', $property->code))
        ->assertOk()
        ->assertJsonPath('facilities.0.name', 'River Safari');

    $other = walkInSafari(Property::factory()->live()->create());
    $book($owner, ['facility_id' => $other->id])->assertSessionHasErrors('facility_id');

    Feature::for($property)->deactivate(Facilities::class);
    $book($owner)->assertNotFound();

    expect(Event::query()->count())->toBe(0);
});
