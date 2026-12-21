<?php

require_once __DIR__.'/../Support/BookingApiSetup.php';

use App\Models\BookingClient;
use App\Models\BookingHold;
use App\Models\BookingHoldLine;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RoomBlock;
use Illuminate\Testing\TestResponse;

/**
 * A property where a child of 12 counts as an adult. Its 2 rooms take 2 adults and 1 child, at RM 100 a night.
 *
 * @return array<string, mixed>
 */
function placementSetup(): array
{
    $setup = bookingApiProperty();
    bookingMicrositeClient();
    PropertyAgeGroup::factory()->for($setup['property'])->create(['min_age' => 0, 'max_age' => 11]);
    $setup['roomType']->update(['max_adults' => 2, 'max_children' => 1]);

    return $setup;
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $body
 */
function postPlacement(array $setup, array $body): TestResponse
{
    return bookingApiPost('properties/'.$setup['property']->code.'/placement', ['arrival' => '2026-10-20', 'departure' => '2026-10-22', ...$body]);
}

/**
 * @param  array<string, mixed>  $setup
 * @return array<string, int>
 */
function placementRooms(array $setup, int $quantity): array
{
    return ['room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id, 'quantity' => $quantity];
}

/**
 * @param  array<string, mixed>  $setup
 * @return array<string, int>
 */
function placementBeds(array $setup, int $quantity): array
{
    return ['room_type_id' => $setup['dorm']->id, 'rate_plan_id' => $setup['bedPlan']->id, 'quantity' => $quantity];
}

/**
 * @return list<array{0: int, 1: list<int>}>
 */
function placedGuests(TestResponse $response): array
{
    return array_map(fn (array $line): array => [$line['adults'], $line['child_ages']], $response->json('lines'));
}

/**
 * @param  array<string, mixed>  $setup
 * @return array<string, mixed>
 */
function placementOffer(TestResponse $response, array $setup, string $roomType = 'roomType'): array
{
    return collect($response->json('offers'))->firstWhere('room_type.id', $setup[$roomType]->id);
}

it('prices each room for the guests it takes, before any room is chosen', function () {
    $setup = placementSetup();

    $response = postPlacement($setup, ['adults' => 3, 'child_ages' => [8, 15]])->assertOk();

    expect($response->json())
        ->lines->toBe([])
        ->unplaced->toBe(['adults' => 3, 'child_ages' => [15, 8]])
        ->pricing->toBeNull()
        ->blocked->toBeNull();
    expect(placementOffer($response, $setup))
        ->guests->toBe(['adults' => 2, 'child_ages' => [8]])
        ->pay_online->total->toBe('200.00');
    expect(placementOffer($response, $setup, 'dorm'))
        ->guests->toBe(['adults' => 1, 'child_ages' => []])
        ->pay_online->total->toBe('80.00');
});

it('fills the chosen rooms, and names the guests with no room yet', function () {
    $setup = placementSetup();
    $party = ['adults' => 3, 'child_ages' => [8, 15]];

    $one = postPlacement($setup, [...$party, 'rooms' => [placementRooms($setup, 1)]])->assertOk();

    expect(placedGuests($one))->toBe([[2, [8]]]);
    expect($one->json('unplaced'))->toBe(['adults' => 1, 'child_ages' => [15]]);
    expect($one->json('pricing.online_total'))->toBe('200.00');
    expect(placementOffer($one, $setup)['guests'])->toBe(['adults' => 1, 'child_ages' => [15]]);

    $two = postPlacement($setup, [...$party, 'rooms' => [placementRooms($setup, 2)]])->assertOk();

    expect(placedGuests($two))->toBe([[2, [8]], [1, [15]]]);
    expect($two->json('unplaced'))->toBe(['adults' => 0, 'child_ages' => []]);
    expect($two->json('pricing.online_total'))->toBe('400.00');
});

it('puts a real adult in every room before a child who counts as an adult', function () {
    $setup = placementSetup();

    $response = postPlacement($setup, ['adults' => 2, 'child_ages' => [15, 16], 'rooms' => [placementRooms($setup, 2)]])->assertOk();

    expect(placedGuests($response))->toBe([[1, [15]], [1, [16]]]);
});

it('places one adult and no children in a dorm bed', function () {
    $setup = placementSetup();

    $response = postPlacement($setup, ['adults' => 3, 'child_ages' => [5], 'rooms' => [placementBeds($setup, 1), placementRooms($setup, 1)]])->assertOk();

    expect(placedGuests($response))->toBe([[1, []], [2, [5]]]);
    expect($response->json('pricing.online_total'))->toBe('280.00');
});

it('leaves the children with no place unplaced when no adult is left for another room', function () {
    $setup = placementSetup();

    $response = postPlacement($setup, ['adults' => 1, 'child_ages' => [5, 6], 'rooms' => [placementRooms($setup, 1)]])->assertOk();

    expect(placedGuests($response))->toBe([[1, [5]]]);
    expect($response->json('unplaced'))->toBe(['adults' => 0, 'child_ages' => [6]]);
});

it('prices a room for the guests it takes on its own once everyone has a room', function () {
    $setup = placementSetup();

    $response = postPlacement($setup, ['adults' => 2, 'rooms' => [placementRooms($setup, 1)]])->assertOk();

    expect(placementOffer($response, $setup)['guests'])->toBe(['adults' => 2, 'child_ages' => []]);
});

it('answers rooms that cannot be booked yet, so the guest can go on choosing', function (Closure $change, string $code) {
    $setup = placementSetup();
    $change($setup);

    $response = postPlacement($setup, ['adults' => 2, 'rooms' => [placementRooms($setup, 1)]])->assertOk();

    expect($response->json())
        ->lines->toHaveCount(1)
        ->pricing->toBeNull()
        ->blocked->code->toBe($code)
        ->blocked->message->not->toBeEmpty()
        ->offers->not->toBeEmpty();
})->with([
    'fewer rooms than the rate needs' => [fn (array $setup) => $setup['plan']->update(['min_rooms' => 2]), 'rooms_below_min'],
    'a room type that sold out' => [function (array $setup) {
        foreach ($setup['rooms'] as $room) {
            RoomBlock::factory()->for($setup['property'])->create(['room_id' => $room->id, 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22']);
        }
    }, 'not_available'],
]);

it('answers lines and a total that a hold accepts, and keeps no rooms itself', function () {
    $setup = placementSetup();
    $placed = postPlacement($setup, ['adults' => 3, 'child_ages' => [8, 15], 'rooms' => [placementRooms($setup, 2)]])->assertOk();

    expect(BookingHold::query()->count())->toBe(0);

    test()->postJson('/api/booking/v1/properties/'.$setup['property']->code.'/holds', [
        'arrival' => '2026-10-20',
        'departure' => '2026-10-22',
        'total' => $placed->json('pricing.online_total'),
        'guest' => ['name' => 'Aisyah Rahman', 'email' => 'aisyah@example.com', 'phone' => '0123456789', 'nationality' => 'MY'],
        'lines' => $placed->json('lines'),
    ], ['Authorization' => 'Bearer '.BOOKING_API_TOKEN, 'X-Guest-IP' => '203.0.113.10', 'Idempotency-Key' => 'placement-test'])->assertCreated();
});

it('answers the most rooms the booking can have now', function (int $adults, int $openLines, int $expiredLines, int $allowed) {
    $setup = placementSetup();
    $client = BookingClient::query()->sole();

    foreach (['open' => $openLines, 'expired' => $expiredLines] as $state => $lines) {
        $factory = BookingHold::factory()->for($setup['property'])->state(['booking_client_id' => $client->id]);
        $hold = ($state === 'open' ? $factory : $factory->pastExpiry())->create();
        BookingHoldLine::factory()->count($lines)->sequence(fn ($sequence) => ['position' => $sequence->index])->create(['booking_hold_id' => $hold->id, 'room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id]);
    }

    // 2 rooms and 3 beds: at most 3 on hold.
    postPlacement($setup, ['adults' => $adults])->assertOk()->assertJsonPath('rooms_allowed', $allowed);
})->with([
    'nothing on hold' => [5, 0, 0, 3],
    'a room on hold for another guest' => [5, 1, 0, 2],
    'a hold past its time does not count' => [5, 0, 2, 3],
    'never more rooms than adults' => [2, 0, 0, 2],
    'never below 0' => [5, 4, 0, 0],
]);

it('refuses a choice it cannot place', function (string $code, Closure $body) {
    $setup = placementSetup();

    postPlacement($setup, ['adults' => 1, ...$body($setup)])->assertUnprocessable()->assertJsonPath('error.code', $code);
})->with([
    'more rooms than adults' => ['too_many_rooms', fn (array $setup) => ['child_ages' => [15], 'rooms' => [placementRooms($setup, 2)]]],
    'a plan that does not sell the room type' => ['plan_not_available', fn (array $setup) => ['rooms' => [[...placementRooms($setup, 1), 'room_type_id' => $setup['dorm']->id]]]],
    'a plan of another property' => ['plan_not_available', fn (array $setup) => ['rooms' => [[...placementRooms($setup, 1), 'rate_plan_id' => RatePlan::factory()->bookableOnline()->create()->id]]]],
    'an arrival past the window' => ['outside_window', fn () => ['arrival' => '2028-01-01', 'departure' => '2028-01-02']],
]);

it('validates the party, the nationality and the rooms', function (string $field, array $body) {
    postPlacement(placementSetup(), ['adults' => 2, ...$body])->assertUnprocessable()->assertJsonValidationErrors($field, 'error.fields');
})->with([
    'no adults' => ['adults', ['adults' => 0]],
    'a child age too high' => ['child_ages.0', ['child_ages' => [18]]],
    'a lowercase nationality' => ['nationality', ['nationality' => 'my']],
    'no quantity' => ['rooms.0.quantity', ['rooms' => [['room_type_id' => 1, 'rate_plan_id' => 1, 'quantity' => 0]]]],
]);

it('answers 404 for a property out of reach', function () {
    $setup = placementSetup();
    $setup['site']->forceFill(['published_at' => null])->save();

    postPlacement($setup, ['adults' => 2])->assertNotFound()->assertJsonPath('error.code', 'property_not_found');
});

it('has its own rate limit, so placing a party still works when the site has used up its calls', function () {
    $setup = placementSetup();

    foreach (range(1, 120) as $request) {
        bookingApiGet('properties/'.$setup['property']->code)->assertOk();
    }

    bookingApiGet('properties/'.$setup['property']->code)->assertTooManyRequests();
    postPlacement($setup, ['adults' => 2])->assertOk();
});

it('limits how often one guest places a party, and no one else', function () {
    $setup = placementSetup();
    $post = fn (string $guestIp): TestResponse => test()->postJson('/api/booking/v1/properties/'.$setup['property']->code.'/placement', [], ['Authorization' => 'Bearer '.BOOKING_API_TOKEN, 'X-Guest-IP' => $guestIp]);

    foreach (range(1, 60) as $request) {
        $post('203.0.113.10')->assertUnprocessable();
    }

    $post('203.0.113.10')->assertTooManyRequests()->assertJsonPath('error.code', 'rate_limited');
    $post('203.0.113.11')->assertUnprocessable();
    bookingApiGet('properties/'.$setup['property']->code)->assertOk();
});

it('limits how often a property places parties when no guest IP is sent', function () {
    $setup = placementSetup();

    foreach (range(1, 600) as $request) {
        postPlacement($setup, [])->assertUnprocessable();
    }

    postPlacement($setup, [])->assertTooManyRequests()->assertJsonPath('error.code', 'rate_limited');
});

it('refuses a stay of more than 365 nights', function () {
    $setup = placementSetup();

    postPlacement($setup, ['adults' => 2, 'departure' => '2027-10-20'])->assertOk();
    postPlacement($setup, ['adults' => 2, 'departure' => '2027-10-21'])->assertUnprocessable()->assertJsonValidationErrors('departure', 'error.fields');
});
