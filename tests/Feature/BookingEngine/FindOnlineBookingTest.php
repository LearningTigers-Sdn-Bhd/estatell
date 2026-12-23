<?php

require_once __DIR__.'/../Support/CurlecSetup.php';

use App\Actions\BookingEngine\PurgeBookingHoldGuestDetails;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Features\BookingEngine;
use App\Models\BookingClient;
use App\Models\BookingHold;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Services\BookingEngine\BookingLookupLockout;
use Database\Factories\BookingSourceFactory;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;

/**
 * A confirmed online booking, booked by aisyah@example.com.
 *
 * @return array{property: Property, hold: BookingHold, reservation: Reservation}
 */
function foundBooking(): array
{
    $setup = curlecSetup();
    $hold = curlecHold($setup);
    curlecOrder($hold);
    postCurlecWebhook(curlecOrderPaid())->assertOk();
    $hold->refresh();

    return ['property' => $setup['property'], 'hold' => $hold, 'reservation' => Reservation::query()->findOrFail($hold->reservation_id)];
}

/**
 * @param  array<string, string>  $body
 */
function findBooking(Property $property, array $body, string $guestIp = '203.0.113.9'): TestResponse
{
    return test()->postJson('/api/booking/v1/properties/'.$property->code.'/bookings/find', $body, [
        'Authorization' => 'Bearer '.BOOKING_API_TOKEN,
        'X-Guest-IP' => $guestIp,
    ]);
}

/** A property with a published site that the microsite's token can reach. */
function lookupProperty(): Property
{
    bookingMicrositeClient();

    return bookingApiProperty()['property'];
}

/**
 * A booking of the property that has no online hold, with one room from 20 to 22 October.
 *
 * @param  array<string, mixed>  $attributes
 */
function deskBooking(Property $property, array $attributes = [], string $name = 'Aisyah binti Rahman', ?string $email = null): Reservation
{
    $guest = Guest::factory()->create(['property_id' => $property->id, 'full_name' => $name, 'email' => $email]);
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id, ...$attributes]);
    ReservationUnit::factory()->create([
        'reservation_id' => $reservation->id,
        'room_type_id' => (RoomType::query()->where('property_id', $property->id)->where('name', 'Garden Room')->first() ?? RoomType::factory()->create(['property_id' => $property->id, 'name' => 'Garden Room']))->id,
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
    ]);

    return $reservation;
}

test('the code and email answer with the booking token', function () {
    ['property' => $property, 'hold' => $hold, 'reservation' => $reservation] = foundBooking();

    findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'])
        ->assertOk()
        ->assertExactJson(['token' => $hold->token]);
});

test('the code and email ignore case and spaces', function () {
    ['property' => $property, 'hold' => $hold, 'reservation' => $reservation] = foundBooking();

    findBooking($property, ['short_code' => ' '.mb_strtolower($reservation->short_code).' ', 'email' => 'AISYAH@Example.com'])
        ->assertOk()
        ->assertJsonPath('token', $hold->token);
});

test('the lookup still works after the hold loses its guest details', function () {
    ['property' => $property, 'hold' => $hold, 'reservation' => $reservation] = foundBooking();
    $this->travel(PurgeBookingHoldGuestDetails::AFTER_DAYS + 1)->days();
    app(PurgeBookingHoldGuestDetails::class)();

    expect($hold->refresh()->guest_email)->toBeNull();

    findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'])
        ->assertOk()
        ->assertJsonPath('token', $hold->token);
});

test('a wrong code and a wrong email answer the same 404', function () {
    ['property' => $property, 'reservation' => $reservation] = foundBooking();

    $wrongCode = findBooking($property, ['short_code' => 'ZZZZZZ', 'email' => 'aisyah@example.com'])->assertNotFound();
    $wrongEmail = findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'someone@example.com'])->assertNotFound();

    expect($wrongCode->json())->toBe($wrongEmail->json())
        ->and($wrongCode->json('error.code'))->toBe('booking_not_found')
        ->and($wrongCode->content())->not->toContain('token"');
});

test('a booker with no email is not found', function () {
    ['property' => $property, 'reservation' => $reservation] = foundBooking();
    Guest::query()->whereKey($reservation->booker_guest_id)->update(['email' => null]);

    findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'])->assertNotFound();
});

test('a booking with no online hold is not found', function () {
    ['property' => $property] = foundBooking();
    $guest = Guest::factory()->create(['property_id' => $property->id, 'email' => 'desk@example.com']);
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id]);

    findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'desk@example.com'])->assertNotFound();
});

test('another property or another client cannot find the booking', function () {
    ['property' => $property, 'hold' => $hold, 'reservation' => $reservation] = foundBooking();
    $body = ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'];
    $other = bookingApiProperty('other-bay')['property'];

    findBooking($other, $body)->assertNotFound()->assertJsonPath('error.code', 'booking_not_found');

    $hold->forceFill(['booking_client_id' => BookingClient::factory()->apiOnly($property)->create()->id])->save();
    findBooking($property, $body)->assertNotFound()->assertJsonPath('error.code', 'booking_not_found');
});

test('a property the client cannot reach answers property_not_found', function () {
    ['property' => $property, 'reservation' => $reservation] = foundBooking();
    Feature::for($property)->deactivate(BookingEngine::class);

    findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'property_not_found');
});

test('a code and a valid email are required', function () {
    ['property' => $property] = foundBooking();

    findBooking($property, ['short_code' => '', 'email' => 'not-an-email'])->assertUnprocessable();
});

test('the eleventh failure locks the address out, even with the right details', function () {
    ['property' => $property, 'reservation' => $reservation] = foundBooking();

    foreach (range(1, 10) as $index) {
        findBooking($property, ['short_code' => 'ZZZZ'.$index, 'email' => 'aisyah@example.com'])->assertNotFound();
    }

    findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'])
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After');

    findBooking($property, ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'], guestIp: '203.0.113.10')->assertOk();
});

test('the lockout leaves the booking endpoints and other properties alone', function () {
    ['property' => $property, 'hold' => $hold] = foundBooking();
    $other = bookingApiProperty('other-bay')['property'];

    foreach (range(1, 11) as $index) {
        findBooking($property, ['short_code' => 'ZZZZ'.$index, 'email' => 'aisyah@example.com']);
    }

    bookingApiGet('bookings/'.$hold->token)->assertOk();
    findBooking($other, ['short_code' => 'ZZZZZZ', 'email' => 'aisyah@example.com'])->assertNotFound();
});

test('a lookup that finds a booking does not count, and does not clear earlier failures', function () {
    ['property' => $property, 'reservation' => $reservation] = foundBooking();
    $right = ['short_code' => $reservation->short_code, 'email' => 'aisyah@example.com'];

    foreach (range(1, 9) as $index) {
        findBooking($property, ['short_code' => 'ZZZZ'.$index, 'email' => 'aisyah@example.com']);
    }

    findBooking($property, $right)->assertOk();
    findBooking($property, $right)->assertOk();
    findBooking($property, ['short_code' => 'ZZZZZZ', 'email' => 'aisyah@example.com'])->assertNotFound();
    findBooking($property, $right)->assertTooManyRequests();
});

test('the lookup does not use the shared api-token limit', function () {
    ['property' => $property] = foundBooking();

    foreach (range(1, 130) as $index) {
        findBooking($property, ['short_code' => 'ZZZZZZ', 'email' => 'aisyah@example.com'], guestIp: '198.51.100.'.($index % 200 + 1));
    }

    bookingApiGet('properties/'.$property->code)->assertOk();
});

test('the managed booking shows the short code', function () {
    ['hold' => $hold, 'reservation' => $reservation] = foundBooking();

    bookingApiGet('bookings/'.$hold->token)->assertOk()->assertJsonPath('short_code', $reservation->short_code);
});

test('a website booking opens with its reference or code and the email', function (string $number) {
    ['property' => $property, 'hold' => $hold, 'reservation' => $reservation] = foundBooking();

    findBooking($property, ['reference' => ' '.mb_strtolower($reservation->{$number}).' ', 'email_or_name' => 'AISYAH@Example.com'])
        ->assertOk()
        ->assertExactJson(['token' => $hold->token]);
})->with(['reference', 'short_code']);

test('a website booking never opens with a name', function () {
    ['property' => $property, 'reservation' => $reservation] = foundBooking();

    findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => $reservation->booker->full_name])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'booking_not_found');
});

test('a website booking made by another client stays hidden', function () {
    ['property' => $property, 'hold' => $hold, 'reservation' => $reservation] = foundBooking();
    $hold->forceFill(['booking_client_id' => BookingClient::factory()->apiOnly($property)->create()->id])->save();

    findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => 'aisyah@example.com'])->assertNotFound();
});

test('an OTA booking shows only its dates, rooms, source and the number typed', function () {
    $property = lookupProperty();
    deskBooking($property, [
        'booking_source_id' => BookingSourceFactory::otaFor($property->id)->id,
        'external_reference' => 'BDC-9996013801',
    ]);

    findBooking($property, ['reference' => ' 9996013801 ', 'email_or_name' => 'Rahman'])
        ->assertOk()
        ->assertExactJson(['booking' => [
            'reference' => '9996013801',
            'status' => 'confirmed',
            'arrival' => '2026-10-20',
            'departure' => '2026-10-22',
            'rooms' => [['room_type' => 'Garden Room', 'status' => 'confirmed']],
            'source' => ['type' => 'ota', 'name' => 'Booking.com'],
        ]]);
});

test('an OTA number matches with or without its channel prefix', function (string $saved, string $typed, bool $found) {
    $property = lookupProperty();
    deskBooking($property, ['external_reference' => $saved]);

    findBooking($property, ['reference' => $typed, 'email_or_name' => 'Aisyah'])->assertStatus($found ? 200 : 404);
})->with([
    'the saved number' => ['BDC-9996013801', 'bdc-9996013801', true],
    'saved by staff without the prefix' => ['9996013801', 'BDC-9996013801', true],
    'another channel' => ['BDC-9996013801', 'EXP-9996013801', false],
    'only the end of the number' => ['RES1234-1', '1', false],
]);

test('the booker name matches by whole words', function (string $typed, bool $found) {
    $property = lookupProperty();
    $reservation = deskBooking($property);

    findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => $typed])->assertStatus($found ? 200 : 404);
})->with([
    'first name' => ['aisyah', true],
    'last name' => ['RAHMAN', true],
    'full name' => ['Aisyah binti Rahman', true],
    'any order, no particle' => ['Rahman, Aisyah', true],
    'only a particle' => ['binti', false],
    'part of a word' => ['Rah', false],
    'one wrong word' => ['Aisyah Tan', false],
]);

test('a staff booking opens with the email and does not name its source', function () {
    $property = lookupProperty();
    $reservation = deskBooking($property, email: 'desk@example.com');

    findBooking($property, ['reference' => $reservation->short_code, 'email_or_name' => 'Desk@example.com'])
        ->assertOk()
        ->assertJsonPath('booking.source', ['type' => 'direct', 'name' => null]);

    findBooking($property, ['reference' => $reservation->short_code, 'email_or_name' => 'other@example.com'])->assertNotFound();
});

test('an agent booking does not show the company name', function () {
    $property = lookupProperty();
    $guest = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Aisyah Rahman']);
    $reservation = Reservation::factory()->company()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id]);

    findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => 'Aisyah'])
        ->assertOk()
        ->assertJsonPath('booking.source', ['type' => 'company', 'name' => 'Travel agent']);
});

test('a cancelled booking says so and keeps its dates', function () {
    $property = lookupProperty();
    $reservation = deskBooking($property);
    $reservation->units()->update(['status' => UnitStatus::Cancelled]);
    $reservation->forceFill(['status' => ReservationStatus::Cancelled])->save();

    findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => 'Aisyah'])
        ->assertOk()
        ->assertJsonPath('booking.status', 'cancelled')
        ->assertJsonPath('booking.arrival', '2026-10-20');
});

test('a number that matches two bookings of the same name opens neither', function () {
    $property = lookupProperty();
    deskBooking($property, ['external_reference' => 'BDC-9996013801']);
    deskBooking($property, ['external_reference' => '9996013801']);

    findBooking($property, ['reference' => '9996013801', 'email_or_name' => 'Aisyah'])->assertNotFound();
});

test('another property and an anonymized guest open nothing', function () {
    $property = lookupProperty();
    $other = bookingApiProperty('other-bay')['property'];
    $reservation = deskBooking($property, ['external_reference' => 'BDC-9996013801']);
    $body = ['reference' => '9996013801', 'email_or_name' => 'Aisyah'];

    findBooking($other, $body)->assertNotFound();

    $reservation->booker->forceFill(['anonymized_at' => now()])->save();
    findBooking($property, $body)->assertNotFound();
});

test('five wrong names lock the number for every address, whatever prefix is typed', function () {
    $property = lookupProperty();
    deskBooking($property, ['external_reference' => '9996013801']);
    $reservation = deskBooking($property, ['external_reference' => 'BDC-1112223334']);

    foreach (['9996013801', 'BDC-9996013801', 'AAA-9996013801', ' bdc-9996013801 ', 'AAA-BDC-9996013801'] as $index => $typed) {
        findBooking($property, ['reference' => $typed, 'email_or_name' => 'Wrong'], guestIp: '198.51.100.'.($index + 1))->assertNotFound();
    }

    $locked = findBooking($property, ['reference' => '9996013801', 'email_or_name' => 'Aisyah'], guestIp: '198.51.100.9')
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'rate_limited');
    expect((int) $locked->headers->get('Retry-After'))->toBe(BookingLookupLockout::REFERENCE_DECAY_SECONDS);

    findBooking($property, ['reference' => $reservation->external_reference, 'email_or_name' => 'Aisyah'], guestIp: '198.51.100.9')->assertOk();
});

test('other spellings of a booking code share its attempts', function () {
    $property = lookupProperty();
    $reservation = deskBooking($property);
    $reservation->forceFill(['short_code' => 'KISS22'])->save();

    foreach (['KISS22', 'kiss22', 'kıss22', 'kiſſ22', 'kiß22'] as $index => $typed) {
        findBooking($property, ['reference' => $typed, 'email_or_name' => 'Wrong'], guestIp: '198.51.100.'.($index + 1))->assertNotFound();
    }

    findBooking($property, ['reference' => 'KISS22', 'email_or_name' => 'Aisyah'], guestIp: '198.51.100.9')->assertTooManyRequests();
});

test('addresses of one network share the failures', function (string $first, string $second, int $status) {
    $property = lookupProperty();
    $reservation = deskBooking($property);

    foreach (range(1, 10) as $index) {
        findBooking($property, ['reference' => 'NONE'.$index, 'email_or_name' => 'Wrong'], guestIp: $first)->assertNotFound();
    }

    findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => 'Aisyah'], guestIp: $second)->assertStatus($status);
})->with([
    'the same IPv6 network' => ['2001:db8:1:2::1', '2001:db8:1:2:aaaa::9', 429],
    'another IPv6 network' => ['2001:db8:1:2::1', '2001:db8:1:3::1', 200],
    'IPv4 written as IPv6' => ['203.0.113.9', '::ffff:203.0.113.9', 429],
]);

test('a locked out address does not use up the attempts of another booking', function () {
    $property = lookupProperty();
    $reservation = deskBooking($property);

    foreach (range(1, 10) as $index) {
        findBooking($property, ['reference' => 'NONE'.$index, 'email_or_name' => 'Wrong'])->assertNotFound();
    }

    foreach (range(1, 6) as $ignored) {
        findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => 'Wrong'])->assertTooManyRequests();
    }

    findBooking($property, ['reference' => $reservation->reference, 'email_or_name' => 'Aisyah'], guestIp: '203.0.113.10')->assertOk();
});

test('an address that opened fifteen bookings waits, whether or not the next one exists', function () {
    $property = lookupProperty();
    $body = ['reference' => deskBooking($property)->reference, 'email_or_name' => 'Aisyah'];

    foreach (range(1, 15) as $ignored) {
        findBooking($property, $body)->assertOk();
    }

    $locked = findBooking($property, $body)->assertTooManyRequests();
    expect((int) $locked->headers->get('Retry-After'))->toBe(BookingLookupLockout::FOUND_DECAY_SECONDS);

    findBooking($property, ['reference' => 'NONE1', 'email_or_name' => 'Aisyah'])->assertTooManyRequests();
    findBooking($property, $body, guestIp: '203.0.113.10')->assertOk();

    $this->travel(BookingLookupLockout::FOUND_DECAY_SECONDS + 1)->seconds();
    findBooking($property, $body)->assertOk();
});

test('a reference needs an email or name and cannot be mixed with a code', function (array $body) {
    $property = lookupProperty();

    findBooking($property, $body)->assertUnprocessable();
})->with([
    'nothing' => [[]],
    'no email or name' => [['reference' => '9996013801']],
    'with a code' => [['reference' => '9996013801', 'email_or_name' => 'Aisyah', 'short_code' => 'K7P2Q', 'email' => 'a@example.com']],
]);
