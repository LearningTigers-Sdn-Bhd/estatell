<?php

use App\Actions\Channels\IngestChannelBooking;
use App\Actions\Channels\StoreChannelRevision;
use App\Enums\ChannelAlertEvent;
use App\Enums\ChargingUnit;
use App\Enums\ReservationStatus;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Models\ChannelAlert;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelConnection;
use App\Models\ChargeItem;
use App\Models\ChargeItemChildPrice;
use App\Models\Guest;
use App\Models\OtaChannel;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;
use App\Models\UnitAddOn;
use App\Notifications\ChannelBookingCancelled;
use App\Notifications\ChannelBookingReceived;
use App\Notifications\ConnectionProblemNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/ChannelBooking.php';

function ingest(array $setup, array $attributes = []): array
{
    $revision = storeChannelRevision($setup, $attributes);
    $result = app(IngestChannelBooking::class)($revision);

    return [$revision->fresh(), $result];
}

test('a new revision becomes a reservation with the OTA source and price, and is acknowledged after the save', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    Notification::fake();

    [$revision, $result] = ingest($setup);

    $reservation = Reservation::query()->with(['units.nights', 'bookingSource', 'booker'])->sole();
    expect($result->ok)->toBeTrue()
        ->and($reservation->external_reference)->toBe('BDC-9996013801')
        ->and($reservation->bookingSource->name)->toBe('Booking.com')
        ->and($reservation->booker->full_name)->toBe('Aina Rahman')
        ->and($reservation->created_by)->toBe($setup['user']->id)
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->units)->toHaveCount(1)
        ->and($reservation->units[0]->nights->sum(fn ($night) => (float) $night->amount))->toBe(200.0)
        ->and($revision->reservation_id)->toBe($reservation->id)
        ->and($revision->processed_at)->not->toBeNull()
        ->and($revision->acknowledged_at)->not->toBeNull()
        ->and($revision->error)->toBeNull()
        ->and(channexAcks())->toHaveCount(1);
    Notification::assertSentTo($setup['user'], ChannelBookingReceived::class);
});

test('a booking is matched to its channel by name, or by Channex code when the name differs', function (string $otaName, string $channelName, string $expected) {
    $setup = channelBookingSetup();
    OtaChannel::query()->where('code', 'booking_com')->update(['name' => $channelName, 'channex_code' => 'BookingCom']);
    OtaChannel::query()->firstOrCreate(['code' => 'other'], ['name' => 'Other', 'sort_order' => 99, 'is_other' => true]);
    fakeChannexAck();

    ingest($setup, ['ota_name' => $otaName]);

    expect(Reservation::query()->sole()->bookingSource->otaChannel->code)->toBe($expected);
})->with([
    'the name' => ['Booking.com', 'Booking.com', 'booking_com'],
    'the code' => ['BookingCom', 'Booking.com', 'booking_com'],
    'the code in another case, after a rename' => ['bookingcom', 'BDC Partners', 'booking_com'],
    'neither' => ['Traveloka', 'Booking.com', 'other'],
]);

test('a new booking keeps the OTA commission and arrival time, and lists its add-ons in the notes without charging them', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    ingest($setup, [
        'ota_commission' => '27.80',
        'arrival_hour' => '9:30',
        'services' => [['type' => 'Breakfast', 'name' => 'Breakfast', 'persons' => 2, 'nights' => 1, 'price_mode' => 'Per person per night', 'price_per_unit' => '10.00', 'total_price' => '20.00']],
    ]);

    $reservation = Reservation::query()->with('units.addOns')->sole();
    expect($reservation->ota_commission)->toBe('27.80')
        ->and($reservation->units[0]->arrival_time)->toStartWith('09:30')
        ->and($reservation->notes)->toContain('Add-ons booked on Booking.com: Breakfast (2 persons, 1 night) MYR 20.00')
        ->and($reservation->units[0]->addOns)->toBeEmpty();
});

test('a modified booking updates the OTA commission, and a booking without one keeps none', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ingest($setup);
    expect(Reservation::query()->sole()->ota_commission)->toBeNull();

    ingest($setup, ['status' => 'modified', 'ota_commission' => '30.98']);

    expect(Reservation::query()->sole()->ota_commission)->toBe('30.98')
        ->and(Activity::query()->where('event', 'reservation.ota_commission_updated')->count())->toBe(1);
});

test('one booking with two rooms is one reservation with two units', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    ingest($setup, ['rooms' => [channelRevisionRoom(), channelRevisionRoom(['amount' => '210.00'])]]);

    $reservation = Reservation::query()->withCount('units')->sole();
    expect($reservation->units_count)->toBe(2);
});

test('an existing guest with the same name and email is the booker', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $guest = Guest::factory()->create(['property_id' => $setup['property']->id, 'full_name' => 'Aina Rahman', 'email' => 'aina@example.com']);

    ingest($setup);

    expect(Reservation::query()->sole()->booker_guest_id)->toBe($guest->id);
});

test('an existing guest with the same email but a different name is not the booker', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $guest = Guest::factory()->create(['property_id' => $setup['property']->id, 'full_name' => 'Farid Rahman', 'email' => 'aina@example.com']);

    ingest($setup);

    expect(Reservation::query()->sole()->booker_guest_id)->not->toBe($guest->id)
        ->and(Guest::query()->where('property_id', $setup['property']->id)->where('full_name', 'Aina Rahman')->exists())->toBeTrue();
});

test('OTA support emails and call center phone numbers are not stored on the guest profile', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    ingest($setup, [
        'customer' => [
            'name' => 'Elvis',
            'surname' => 'Jayvier',
            'mail' => 'lodgingsupport@trip.com',
            'phone' => '+601546000327',
            'country' => 'MY',
        ],
    ]);

    $guest = Guest::query()->where('property_id', $setup['property']->id)->where('full_name', 'Elvis Jayvier')->sole();
    expect($guest->email)->toBeNull()
        ->and($guest->phone)->toBeNull();
});

test('different guests sharing an OTA support email create separate profiles', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    ingest($setup, [
        'booking_id' => 'booking-1',
        'unique_id' => 'CTP-1',
        'customer' => [
            'name' => 'Elvis',
            'surname' => 'Jayvier',
            'mail' => 'lodgingsupport@trip.com',
            'phone' => '+601546000327',
            'country' => 'MY',
        ],
    ]);

    ingest($setup, [
        'booking_id' => 'booking-2',
        'unique_id' => 'CTP-2',
        'customer' => [
            'name' => 'Asraf',
            'surname' => 'Amilnulla',
            'mail' => 'lodgingsupport@trip.com',
            'phone' => '+601546000327',
            'country' => 'MY',
        ],
    ]);

    $elvis = Guest::query()->where('property_id', $setup['property']->id)->where('full_name', 'Elvis Jayvier')->sole();
    $asraf = Guest::query()->where('property_id', $setup['property']->id)->where('full_name', 'Asraf Amilnulla')->sole();

    expect($elvis->id)->not->toBe($asraf->id);
});

test('a stay with no rates and no room left is still accepted at the OTA price', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $room = ['checkin_date' => '2026-12-01', 'checkout_date' => '2026-12-04', 'amount' => '301.00'];

    [, $result] = ingest($setup, ['arrival_date' => '2026-12-01', 'departure_date' => '2026-12-04', 'rooms' => array_fill(0, 3, channelRevisionRoom($room))]);

    $reservation = Reservation::query()->with('units.nights')->sole();
    expect($result->ok)->toBeTrue()
        ->and($reservation->units)->toHaveCount(3)
        ->and($reservation->units[0]->nights->pluck('amount')->map(fn ($amount) => (float) $amount)->sum())->toBe(301.0);
});

test('an unmapped room is refused: no reservation, an error, and no acknowledgement', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    [$revision, $result] = ingest($setup, ['rooms' => [channelRevisionRoom(['room_type_id' => null, 'rate_plan_id' => null])]]);

    expect($result->ok)->toBeFalse()
        ->and(Reservation::query()->count())->toBe(0)
        ->and($revision->error)->toContain('not mapped')
        ->and($revision->processed_at)->toBeNull()
        ->and($revision->acknowledged_at)->toBeNull()
        ->and(channexAcks())->toBe([]);
});

/**
 * An Agoda connection on the setup's channel property whose rate plan for unmapped rates is the given plan, and the
 * payload of an Agoda booking on its Dynamic Rates rate (no Channex rate plan) for the setup's room type.
 *
 * @return array<string, mixed>
 */
function unmappedAgodaRate(array $setup, ?int $unmappedRatePlanId, string $channelId = 'agoda-channel'): array
{
    ChannelConnection::factory()->create([
        'channel_property_id' => $setup['channelProperty']->id,
        'ota_channel_id' => OtaChannel::query()->where('code', 'agoda')->firstOrFail()->id,
        'external_channel_id' => 'agoda-channel',
        'unmapped_rate_plan_id' => $unmappedRatePlanId,
    ]);

    return [
        'ota_name' => 'Agoda',
        'unique_id' => 'AGO-1805944686',
        'channel_id' => $channelId,
        'notes' => 'Payment Collect: OTA collect',
        'rooms' => [channelRevisionRoom(['rate_plan_id' => null, 'amount' => '380.59', 'meta' => ['room_type_code' => '75448181', 'rate_plan_code' => '23818967']])],
    ];
}

test('a booking on an unmapped OTA rate is saved on the connection plan for unmapped rates at the OTA price, with a note', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    [$revision, $result] = ingest($setup, unmappedAgodaRate($setup, $setup['plan']->id));

    $reservation = Reservation::query()->with('units.nights')->sole();
    expect($result->ok)->toBeTrue()
        ->and($reservation->units)->toHaveCount(1)
        ->and($reservation->units[0]->room_type_id)->toBe($setup['roomType']->id)
        ->and($reservation->units[0]->rate_plan_id)->toBe($setup['plan']->id)
        ->and(round($reservation->units[0]->nights->sum(fn ($night) => (float) $night->amount), 2))->toBe(380.59)
        ->and($reservation->notes)->toBe("Payment Collect: OTA collect\n\nAgoda rate 23818967 is not mapped on the Channel Manager. Saved on {$setup['plan']->name} at the Agoda price.")
        ->and($revision->error)->toBeNull()
        ->and($revision->acknowledged_at)->not->toBeNull();
});

test('a booking on an unmapped OTA rate is refused when its connection has no plan for unmapped rates', function (Closure $arrange) {
    $setup = channelBookingSetup();
    fakeChannexAck();

    [$revision, $result] = ingest($setup, $arrange($setup));

    expect($result->ok)->toBeFalse()
        ->and($revision->error)->toBe('Room 1 is not mapped to a rate plan.')
        ->and(Reservation::query()->count())->toBe(0)
        ->and(channexAcks())->toBe([]);
})->with([
    'no plan chosen' => [fn (array $setup): array => unmappedAgodaRate($setup, null)],
    'another connection has a plan' => [fn (array $setup): array => unmappedAgodaRate($setup, $setup['plan']->id, channelId: 'other-channel')],
    'the plan is not on the room type' => [fn (array $setup): array => unmappedAgodaRate($setup, RatePlan::factory()->for($setup['property'])->create()->id)],
]);

test('a booking in another currency is refused', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    [$revision] = ingest($setup, ['currency' => 'USD']);

    expect($revision->error)->toContain('USD')
        ->and(Reservation::query()->count())->toBe(0);
});

test('a retry after the mapping is fixed saves the booking once', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $setup['channelProperty']->ratePlanMappings()->delete();
    [$revision] = ingest($setup);
    expect($revision->error)->not->toBeNull();

    $setup['channelProperty']->ratePlanMappings()->create(['room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id, 'external_rate_plan_id' => 'plan-1']);
    $result = app(IngestChannelBooking::class)($revision);

    expect($result->ok)->toBeTrue()
        ->and(Reservation::query()->count())->toBe(1)
        ->and($revision->fresh()->error)->toBeNull()
        ->and($revision->fresh()->acknowledged_at)->not->toBeNull();
});

test('when Channex does not take the acknowledgement the booking stays saved, and the next try only acknowledges', function () {
    $setup = channelBookingSetup();
    Notification::fake();
    fakeChannexAck(500);

    [$revision, $result] = ingest($setup);

    expect($result->ok)->toBeFalse()
        ->and($revision->processed_at)->not->toBeNull()
        ->and($revision->acknowledged_at)->toBeNull()
        ->and(Reservation::query()->count())->toBe(1);

    resetChannexFake();
    fakeChannexAck();
    $again = app(IngestChannelBooking::class)($revision);

    expect($again->ok)->toBeTrue()
        ->and(Reservation::query()->count())->toBe(1)
        ->and($revision->fresh()->acknowledged_at)->not->toBeNull();
    Notification::assertSentToTimes($setup['user'], ChannelBookingReceived::class, 1);
});

test('a modified revision changes the dates and adds a room', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ingest($setup);

    [$revision, $result] = ingest($setup, [
        'status' => 'modified',
        'arrival_date' => '2026-10-21',
        'departure_date' => '2026-10-24',
        'rooms' => [
            channelRevisionRoom(['checkin_date' => '2026-10-21', 'checkout_date' => '2026-10-24', 'amount' => '300.00']),
            channelRevisionRoom(['checkin_date' => '2026-10-21', 'checkout_date' => '2026-10-22', 'amount' => '100.00']),
        ],
    ]);

    $units = Reservation::query()->sole()->units()->orderBy('id')->get();
    expect($result->ok)->toBeTrue()
        ->and($units)->toHaveCount(2)
        ->and($units[0]->arrival_date->toDateString())->toBe('2026-10-21')
        ->and($units[0]->departure_date->toDateString())->toBe('2026-10-24')
        ->and($revision->reservation_id)->toBe(Reservation::query()->sole()->id);
});

/** The room revenue and discount codes a property gets when it is set up, which `ChangeNightPrice` needs. */
function channelPricingCodes(array $setup): void
{
    TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $setup['property']->id]);
    TransactionCode::factory()->system(SystemTransactionCode::Discount)->create(['property_id' => $setup['property']->id]);
}

/** @return list<float> The night prices of the reservation's first unit, by date. */
function reservationNightAmounts(): array
{
    return Reservation::query()->sole()->units()->orderBy('id')->firstOrFail()->nights()->orderBy('date')->pluck('amount')->map(fn ($amount) => (float) $amount)->all();
}

test('a modified revision that lengthens the stay prices the added night at the OTA price', function () {
    $setup = channelBookingSetup();
    channelPricingCodes($setup);
    fakeChannexAck();
    ingest($setup);
    expect(reservationNightAmounts())->toBe([100.0, 100.0]);

    ingest($setup, [
        'status' => 'modified',
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-23',
        'rooms' => [channelRevisionRoom(['checkout_date' => '2026-10-23', 'amount' => '450.00'])],
    ]);

    expect(reservationNightAmounts())->toBe([150.0, 150.0, 150.0]);
});

test('a modified revision with day amounts gives each night its own price', function () {
    $setup = channelBookingSetup();
    channelPricingCodes($setup);
    fakeChannexAck();
    ingest($setup);

    ingest($setup, [
        'status' => 'modified',
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-23',
        'rooms' => [channelRevisionRoom([
            'checkout_date' => '2026-10-23',
            'amount' => '295.50',
            'days' => ['2026-10-20' => '80.00', '2026-10-21' => '120.00', '2026-10-22' => '95.50'],
        ])],
    ]);

    expect(reservationNightAmounts())->toBe([80.0, 120.0, 95.5]);
});

test('a modified revision with a new room price reprices the nights when the dates stay', function () {
    $setup = channelBookingSetup();
    channelPricingCodes($setup);
    fakeChannexAck();
    ingest($setup);

    ingest($setup, ['status' => 'modified', 'rooms' => [channelRevisionRoom(['amount' => '261.00'])]]);

    expect(reservationNightAmounts())->toBe([130.5, 130.5]);
});

test('a modified revision that keeps the price leaves the nights and the log alone', function () {
    $setup = channelBookingSetup();
    channelPricingCodes($setup);
    fakeChannexAck();
    ingest($setup);
    $before = Activity::query()->where('event', 'like', '%price%')->count();

    ingest($setup, ['status' => 'modified']);

    expect(reservationNightAmounts())->toBe([100.0, 100.0])
        ->and(Activity::query()->where('event', 'like', '%price%')->count())->toBe($before);
});

test('a modified revision with fewer rooms cancels the extra unit without a fee', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ingest($setup, ['rooms' => [channelRevisionRoom(), channelRevisionRoom()]]);

    ingest($setup, ['status' => 'modified']);

    $units = Reservation::query()->sole()->units()->orderBy('id')->get();
    expect($units->pluck('status')->all())->toBe([UnitStatus::Confirmed, UnitStatus::Cancelled]);
});

test('a cancelled revision cancels the reservation and tells staff', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    Notification::fake();
    ingest($setup);

    [, $result] = ingest($setup, ['status' => 'cancelled']);

    $reservation = Reservation::query()->sole();
    expect($result->ok)->toBeTrue()
        ->and($reservation->status)->toBe(ReservationStatus::Cancelled)
        ->and($reservation->units()->where('status', '<>', UnitStatus::Cancelled)->count())->toBe(0);
    Notification::assertSentTo($setup['user'], ChannelBookingCancelled::class);
});

test('a modified revision whose first revision was never saved is refused', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    [$revision, $result] = ingest($setup, ['status' => 'modified']);

    expect($result->ok)->toBeFalse()
        ->and($revision->error)->toContain('earlier revision')
        ->and(channexAcks())->toBe([]);
});

test('a property with no owner refuses the booking', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    DB::table('model_has_roles')->where('model_id', $setup['user']->id)->delete();

    [$revision] = ingest($setup);

    expect($revision->error)->toContain('no owner')
        ->and(Reservation::query()->count())->toBe(0);
});

test('a duplicate revision is stored once', function () {
    $setup = channelBookingSetup();
    $payload = channelRevisionPayload(['id' => 'rev-1']);

    $first = app(StoreChannelRevision::class)($setup['channelProperty'], $payload);
    $second = app(StoreChannelRevision::class)($setup['channelProperty'], $payload);

    expect($second->id)->toBe($first->id)
        ->and(ChannelBookingRevision::query()->count())->toBe(1);
});

test('a revision with an unknown status is not stored', function () {
    $setup = channelBookingSetup();

    expect(app(StoreChannelRevision::class)($setup['channelProperty'], channelRevisionPayload(['status' => 'odd'])))->toBeNull()
        ->and(ChannelBookingRevision::query()->count())->toBe(0);
});

test('with auto-assign on each unit of a new OTA booking gets its own room', function () {
    $setup = channelBookingSetup();
    $setup['property']->settings->forceFill(['auto_assign_rooms' => true])->save();
    fakeChannexAck();

    ingest($setup, ['rooms' => [channelRevisionRoom(), channelRevisionRoom()]]);

    $rooms = Reservation::query()->sole()->units()->orderBy('id')->get()
        ->map(fn ($unit) => $unit->nights()->pluck('room_id')->unique()->values()->all());

    expect($rooms->flatten()->sort()->values()->all())->toBe(collect($setup['rooms'])->pluck('id')->sort()->values()->all());
});

test('a modified revision whose longer stay loses the room moves the unit to a room free for the whole stay', function () {
    $setup = channelBookingSetup();
    $setup['property']->settings->forceFill(['auto_assign_rooms' => true])->save();
    fakeChannexAck();
    ingest($setup);
    $unit = Reservation::query()->sole()->units()->sole();
    $first = $unit->nights()->value('room_id');
    $other = collect($setup['rooms'])->firstWhere(fn ($room) => $room->id !== $first);
    $taker = ReservationUnit::factory()->withNights()->create(['property_id' => $setup['property']->id, 'room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id, 'arrival_date' => '2026-10-22', 'departure_date' => '2026-10-23']);
    $taker->nights()->update(['room_id' => $first]);

    [, $result] = ingest($setup, [
        'status' => 'modified',
        'departure_date' => '2026-10-23',
        'rooms' => [channelRevisionRoom(['checkout_date' => '2026-10-23', 'amount' => '300.00'])],
    ]);

    expect($result->ok)->toBeTrue()
        ->and($unit->nights()->orderBy('date')->pluck('room_id')->all())->toBe([$other->id, $other->id, $other->id]);
});

test('the booker is the primary guest of every unit of a new OTA booking', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();

    ingest($setup, ['rooms' => [channelRevisionRoom(), channelRevisionRoom()]]);

    $reservation = Reservation::query()->with('units.guests')->sole();

    expect($reservation->units)->toHaveCount(2)
        ->and($reservation->units->map(fn (ReservationUnit $unit): array => $unit->guests->map(fn ($guest): array => [$guest->guest_id, $guest->is_primary])->all())->all())
        ->toBe([[[$reservation->booker_guest_id, true]], [[$reservation->booker_guest_id, true]]]);
});

test('a room added by a modified revision gets the booker as its primary guest', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ingest($setup);

    ingest($setup, ['status' => 'modified', 'rooms' => [channelRevisionRoom(), channelRevisionRoom()]]);

    $reservation = Reservation::query()->sole();
    $added = $reservation->units()->latest('id')->first();

    expect($reservation->units()->count())->toBe(2)
        ->and($added->guests()->sole()->guest_id)->toBe($reservation->booker_guest_id)
        ->and($added->guests()->sole()->is_primary)->toBeTrue();
});

test('a new OTA booking gets the items added to channel bookings, and not the other auto-add items', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $jetty = ChargeItem::factory()->for($setup['property'])->create([
        'name' => 'Tourist Jetty Fee', 'default_amount' => '10.00', 'charging_unit' => ChargingUnit::PerGuest,
        'auto_add' => true, 'auto_add_channels' => true,
    ]);
    ChargeItem::factory()->for($setup['property'])->create([
        'name' => 'Cleaning fee', 'default_amount' => '30.00', 'charging_unit' => ChargingUnit::PerStay, 'auto_add' => true,
    ]);

    [, $result] = ingest($setup);

    $addOns = UnitAddOn::query()->get();
    expect($result->ok)->toBeTrue()
        ->and($addOns)->toHaveCount(1)
        ->and($addOns[0]->charge_item_id)->toBe($jetty->id)
        ->and($addOns[0]->quantity)->toBe(2)
        ->and($addOns[0]->unit_amount)->toBe('10.00');
});

test('a room added by a modified revision gets the items added to channel bookings', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ChargeItem::factory()->for($setup['property'])->create([
        'default_amount' => '10.00', 'charging_unit' => ChargingUnit::PerGuest, 'auto_add' => true, 'auto_add_channels' => true,
    ]);
    ingest($setup);

    ingest($setup, ['status' => 'modified', 'rooms' => [channelRevisionRoom(), channelRevisionRoom()]]);

    $units = Reservation::query()->sole()->units()->withCount('addOns')->orderBy('id')->get();
    expect($units->pluck('add_ons_count')->all())->toBe([1, 1]);
});

test('an OTA booking is still saved when an item for channel bookings refuses the room', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ChargeItem::factory()->for($setup['property'])->create([
        'default_amount' => '10.00', 'charging_unit' => ChargingUnit::PerGuestNight, 'auto_add' => true, 'auto_add_channels' => true,
    ]);

    [, $result] = ingest($setup, [
        'arrival_date' => '2026-10-01',
        'departure_date' => '2026-10-02',
        'rooms' => [channelRevisionRoom(['checkin_date' => '2026-10-01', 'checkout_date' => '2026-10-02', 'amount' => '100.00'])],
    ]);

    expect($result->ok)->toBeTrue()
        ->and(Reservation::query()->count())->toBe(1)
        ->and(UnitAddOn::query()->count())->toBe(0);
});

test('a modified revision with other guests changes the unit party, keeps the OTA price and resizes the jetty fee', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $jetty = ChargeItem::factory()->for($setup['property'])->create([
        'default_amount' => '10.00', 'charging_unit' => ChargingUnit::PerGuest, 'auto_add' => true, 'auto_add_channels' => true,
    ]);
    ingest($setup);
    $nights = reservationNightAmounts();

    [, $result] = ingest($setup, ['status' => 'modified', 'rooms' => [channelRevisionRoom(['occupancy' => ['adults' => 3, 'children' => 1, 'infants' => 0]])]]);

    $unit = Reservation::query()->sole()->units()->sole();
    expect($result->ok)->toBeTrue()
        ->and($unit->adults)->toBe(3)
        ->and($unit->children)->toBe(1)
        ->and(reservationNightAmounts())->toBe($nights)
        ->and(UnitAddOn::query()->where('charge_item_id', $jetty->id)->sum('quantity'))->toBe(4);
});

test('an OTA child with no age pays the child price of the jetty fee, and an infant with an age is free', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $jetty = ChargeItem::factory()->for($setup['property'])->create([
        'default_amount' => '10.00', 'charging_unit' => ChargingUnit::PerGuest, 'auto_add' => true, 'auto_add_channels' => true,
    ]);
    $infant = PropertyAgeGroup::factory()->for($setup['property'])->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 2]);
    $child = PropertyAgeGroup::factory()->for($setup['property'])->create(['label' => 'Child', 'min_age' => 3, 'max_age' => 11]);
    ChargeItemChildPrice::factory()->free()->create(['charge_item_id' => $jetty->id, 'property_age_group_id' => $infant->id]);
    ChargeItemChildPrice::factory()->percent('50.00')->create(['charge_item_id' => $jetty->id, 'property_age_group_id' => $child->id]);

    ingest($setup, ['rooms' => [channelRevisionRoom(['occupancy' => ['adults' => 2, 'children' => 1, 'infants' => 1]])]]);

    $unit = Reservation::query()->sole()->units()->sole();
    expect($unit->children)->toBe(2)
        ->and($unit->childAges()->orderBy('age')->pluck('age')->all())->toBe([0, 5]);
    expect(UnitAddOn::query()->orderBy('id')->get()->map(fn (UnitAddOn $addOn): array => [$addOn->property_age_group_id, $addOn->quantity, $addOn->unit_amount])->all())
        ->toBe([[null, 2, '10.00'], [$child->id, 1, '5.00']]);
});

test('a cancellation of a booking estatell does not have is accepted and staff are asked to check', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    Notification::fake();

    [$revision, $result] = ingest($setup, ['status' => 'cancelled']);

    expect($result->ok)->toBeTrue()
        ->and($revision->refresh()->acknowledged_at)->not->toBeNull()
        ->and($revision->error)->toBeNull()
        ->and(ChannelAlert::query()->sole()->event)->toBe(ChannelAlertEvent::CancellationNotApplied)
        ->and(ChannelAlert::query()->sole()->payload['message'])->toContain('BDC-9996013801');
    Notification::assertSentTo($setup['user'], ConnectionProblemNotification::class);
});

test('a cancellation of a checked-in guest leaves the stay and asks staff to check', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ingest($setup);
    Reservation::query()->sole()->units()->sole()->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();
    Notification::fake();

    [, $result] = ingest($setup, ['status' => 'cancelled', 'amount' => '100.00']);

    expect($result->ok)->toBeTrue()
        ->and(Reservation::query()->sole()->units()->sole()->status)->toBe(UnitStatus::CheckedIn)
        ->and(ChannelAlert::query()->sole()->payload['message'])->toContain('checked in')->toContain('MYR 100.00');
    Notification::assertSentTo($setup['user'], ConnectionProblemNotification::class);
    Notification::assertNotSentTo($setup['user'], ChannelBookingCancelled::class);
});

test('a booking that could not be saved and was then cancelled is never saved by a retry', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    [$new] = ingest($setup, ['currency' => 'USD']);
    expect($new->refresh()->error)->not->toBeNull();
    ingest($setup, ['status' => 'cancelled']);
    $new->update(['payload' => [...$new->payload, 'currency' => 'MYR']]);

    app(IngestChannelBooking::class)($new->refresh());

    expect(Reservation::query()->count())->toBe(0)
        ->and($new->refresh()->acknowledged_at)->not->toBeNull();
});

test('a booking that names the OTA by its adapter code goes to that OTA\'s own source', function (string $otaName) {
    $setup = channelBookingSetup();
    fakeChannexAck();
    $tripCom = OtaChannel::factory()->create(['code' => 'trip_com', 'name' => 'Trip.com', 'channex_code' => 'CTrip']);

    ingest($setup, ['ota_name' => $otaName]);

    $source = Reservation::query()->sole()->bookingSource;
    expect($source->name)->toBe('Trip.com')->and($source->ota_channel_id)->toBe($tripCom->id);
})->with(['the code' => 'CTrip', 'our name' => 'Trip.com', 'another case' => 'ctrip']);

test('a saved booking keeps its source when a later change names the OTA by its code', function () {
    $setup = channelBookingSetup();
    fakeChannexAck();
    ingest($setup, ['ota_name' => 'CTrip']);
    $saved = Reservation::query()->sole();
    OtaChannel::factory()->create(['code' => 'trip_com', 'name' => 'Trip.com', 'channex_code' => 'CTrip']);

    [, $result] = ingest($setup, ['ota_name' => 'CTrip', 'status' => 'modified', 'notes' => 'Late arrival']);
    [, $cancelled] = ingest($setup, ['ota_name' => 'CTrip', 'status' => 'cancelled']);

    $reservation = Reservation::query()->sole();
    expect($result->ok)->toBeTrue()->and($cancelled->ok)->toBeTrue()
        ->and($reservation->id)->toBe($saved->id)
        ->and($reservation->status)->toBe(ReservationStatus::Cancelled)
        ->and($reservation->booking_source_id)->toBe($saved->booking_source_id)
        ->and($reservation->bookingSource->name)->toBe('CTrip');
});
