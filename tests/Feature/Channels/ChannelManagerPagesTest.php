<?php

use App\Actions\Channels\IngestChannelBooking;
use App\Enums\ChannelAlertEvent;
use App\Enums\ChannelConnectionStatus;
use App\Enums\PermissionEnum;
use App\Features\ChannelManager;
use App\Models\ChannelAlert;
use App\Models\ChannelAriChange;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelConnection;
use App\Models\ChannelOtaMapping;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Models\PropertyOtaCredential;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ChannelBooking.php';

/** The channel booking setup with the feature on, and Agoda connected and live. */
function channelManagerSetup(): array
{
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $connection = ChannelConnection::factory()->for($setup['channelProperty'])->create([
        'ota_channel_id' => OtaChannel::query()->where('code', 'agoda')->sole()->id,
        'external_channel_id' => 'channel-1',
        'settings' => ['hotel_id' => '777001'],
        'status' => ChannelConnectionStatus::Active,
        'activated_at' => now(),
    ]);
    ChannelOtaMapping::factory()->create([
        'channel_connection_id' => $connection->id,
        'channel_rate_plan_mapping_id' => $setup['channelProperty']->ratePlanMappings()->sole()->id,
        'occupancy' => 2, 'ota_room_code' => 'ROOM9', 'ota_rate_code' => 'RATE9',
    ]);

    return [...$setup, 'connection' => $connection];
}

/** What the channel manager holds for the first inventory screen. */
function fakeChannelInventory(array $availability = [], array $restrictions = []): void
{
    Http::fake([
        '*/availability?*' => Http::response(['data' => ['room-1' => $availability]]),
        '*/restrictions?*' => Http::response(['data' => ['plan-1' => $restrictions]]),
    ]);
}

const CHANNEL_MANAGER_PAGES = ['overview', 'inventory', 'bookings', 'channels', 'activity'];

test('a hotel opens its Channel Manager, and no page names the provider, its ids or its errors', function (string $page) {
    $setup = channelManagerSetup();
    fakeChannelInventory();
    $setup['channelProperty']->update(['last_error' => 'secret-error']);
    $setup['connection']->update(['last_error' => 'secret-error']);
    storeChannelRevision($setup)->update(['error' => 'secret-error']);
    ChannelAriChange::factory()->create(['channel_property_id' => $setup['channelProperty']->id, 'room_type_id' => $setup['roomType']->id, 'rate_plan_id' => null, 'last_error' => 'secret-error', 'sent_at' => null]);
    ChannelAlert::factory()->create(['channel_property_id' => $setup['channelProperty']->id, 'payload' => ['message' => 'secret-error']]);

    $props = $this->actingAs($setup['user'])->get(route("channel-manager.{$page}", $setup['property']->code))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->component("channel-manager/{$page}"))
        ->inertiaProps();
    $own = json_encode(array_diff_key($props, array_flip(['navigation'])));

    expect(strtolower($own))->not->toContain('channex')
        ->and($own)->not->toContain('secret-error')->not->toContain('channel-1')->not->toContain('prop-1')->not->toContain('ROOM9');
})->with(['overview', 'bookings', 'reviews']);

test('a hotel cannot open another hotel, and needs the permission and the feature', function (string $page) {
    $setup = channelManagerSetup();
    $other = Property::factory()->live()->create();
    Feature::for($other)->activate(ChannelManager::class);

    $this->actingAs($setup['user'])->get(route("channel-manager.{$page}", $other->code))->assertNotFound();

    $viewer = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReservationsView])->create();
    $this->actingAs($viewer)->get(route("channel-manager.{$page}", $setup['property']->code))->assertForbidden();

    Feature::for($setup['property'])->deactivate(ChannelManager::class);
    $this->actingAs($setup['user'])->get(route("channel-manager.{$page}", $setup['property']->code))->assertNotFound();
})->with(['overview', 'bookings', 'reviews']);

test('staff cannot open the admin Channel Manager', function (string $page) {
    $setup = channelManagerSetup();

    $this->actingAs($setup['user'])->get(route("admin.channel-manager.{$page}"))->assertNotFound();
})->with(CHANNEL_MANAGER_PAGES);

test('admins open every page for all properties and for one, and an unknown property is a 404', function (string $page) {
    $setup = channelManagerSetup();
    fakeChannelInventory();
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route("admin.channel-manager.{$page}"))->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->component("admin/channel-manager/{$page}")->where('selected', '')->has('properties', 1));
    $this->get(route("admin.channel-manager.{$page}", ['property' => $setup['property']->code]))->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->where('selected', $setup['property']->code));
    $this->get(route("admin.channel-manager.{$page}", ['property' => 'XX9999']))->assertNotFound();
})->with(CHANNEL_MANAGER_PAGES);

test('the admin overview counts live channels, alerts and bookings that are not saved', function () {
    $setup = channelManagerSetup();
    ChannelAlert::factory()->create(['channel_property_id' => $setup['channelProperty']->id, 'event' => ChannelAlertEvent::SyncError]);
    storeChannelRevision($setup)->update(['error' => 'No rate plan']);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.overview'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.properties', 1)
            ->where('overview.live', 1)
            ->where('overview.needAction', 2)
            ->where('overview.bookingsToday', 1)
            ->where('overview.rows.0.status.label', '2 alerts')
            ->has('overview.latest', 2));
});

test('the admin overview counts and sums the new bookings of the last 30 days by OTA', function () {
    $setup = channelManagerSetup();
    storeChannelRevision($setup, ['ota_name' => 'Agoda', 'amount' => '100.50']);
    storeChannelRevision($setup, ['ota_name' => 'Agoda', 'amount' => '200.00']);
    storeChannelRevision($setup, ['ota_name' => 'Booking.com', 'amount' => '150.00']);
    $old = storeChannelRevision($setup, ['ota_name' => 'Agoda', 'amount' => '999.00']);
    ChannelBookingRevision::query()->whereKey($old->id)->update(['created_at' => now()->subDays(40)]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.overview'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.sources.0', ['name' => 'Agoda', 'bookings' => 2, 'amount' => '300.50', 'currency' => 'MYR', 'share' => 67, 'lastYearBookings' => null, 'lastYearAmount' => null])
            ->where('overview.sources.1.name', 'Booking.com')
            ->where('overview.sources.1.share', 33)
            ->has('overview.sources', 2));
});

test('the admin overview counts the bookings of the dates picked, and compares them with a year earlier', function () {
    $setup = channelManagerSetup();
    $at = function (string $date, array $attributes) use ($setup): void {
        ChannelBookingRevision::query()->whereKey(storeChannelRevision($setup, $attributes)->id)->update(['created_at' => $date]);
    };
    $at('2026-10-13 04:00', ['ota_name' => 'Agoda', 'amount' => '100.00']);
    $at('2026-09-01 04:00', ['ota_name' => 'Agoda', 'amount' => '200.00']);
    $at('2026-02-10 04:00', ['ota_name' => 'Agoda', 'amount' => '300.00']);
    $at('2025-10-10 04:00', ['ota_name' => 'Agoda', 'amount' => '50.00']);
    $at('2025-10-11 04:00', ['ota_name' => 'Agoda', 'amount' => '50.00']);
    $at('2025-10-12 04:00', ['ota_name' => 'Booking.com', 'amount' => '80.00']);
    $this->actingAs(User::factory()->admin()->create());
    $overview = fn (array $query): array => $this->get(route('admin.channel-manager.overview', $query))->inertiaProps('overview');

    expect($overview(['period' => '7d']))->sources->toHaveCount(1)->sources->{0}->bookings->toBe(1)
        ->and($overview(['period' => '90d'])['sources'][0]['bookings'])->toBe(2)
        ->and($overview(['period' => 'q1']))->sourcesFrom->toBe('2026-01-01')->sourcesTo->toBe('2026-03-31')->sources->{0}->amount->toBe('300.00')
        ->and($overview(['period' => 'q4']))->sourcesFrom->toBe('2026-10-01')->sourcesTo->toBe('2026-10-14');

    $compared = $overview(['period' => '7d', 'compare' => '1']);

    expect($compared['compare'])->toBeTrue()
        ->and($compared['sources'])->toBe([
            ['name' => 'Agoda', 'bookings' => 1, 'amount' => '100.00', 'currency' => 'MYR', 'share' => 100, 'lastYearBookings' => 2, 'lastYearAmount' => '100.00'],
            ['name' => 'Booking.com', 'bookings' => 0, 'amount' => '0.00', 'currency' => 'MYR', 'share' => 0, 'lastYearBookings' => 1, 'lastYearAmount' => '80.00'],
        ]);
});

test('the hotel sees each OTA with its hotel ID, and whether it is connected and mapped', function () {
    $setup = channelManagerSetup();
    $bookingCom = OtaChannel::query()->where('code', 'booking_com')->sole();
    PropertyOtaCredential::factory()->for($setup['property'])->create(['ota_channel_id' => $bookingCom->id, 'property_code' => '1234567']);
    $otas = fn (): array => $this->actingAs($setup['user'])->get(route('channel-manager.overview', $setup['property']->code))->inertiaProps('otas');
    $status = fn (array $ota): array => [$ota['connection']['label'], $ota['mapping']['label']];

    [$agoda, $booking] = collect($otas())->keyBy('name')->only(['Agoda', 'Booking.com'])->values()->all();
    expect($agoda['hotelId'])->toBe('777001')
        ->and($status($agoda))->toBe(['Connected', 'Mapped'])
        ->and($booking['hotelId'])->toBe('1234567')
        ->and($status($booking))->toBe(['Not connected', 'Unmapped']);

    $setup['connection']->update(['status' => ChannelConnectionStatus::Mapped]);
    $setup['connection']->otaMappings()->delete();
    expect($status(collect($otas())->firstWhere('name', 'Agoda')))->toBe(['Not connected', 'Unmapped']);
});

test('the admin channels page shows when a paused connection is deleted', function () {
    $setup = channelManagerSetup();
    ChannelAlert::factory()->create(['channel_property_id' => $setup['channelProperty']->id, 'event' => ChannelAlertEvent::ChannelRemovalWarning, 'payload' => ['channel_id' => 'channel-1', 'removal_date' => '2026-11-10']]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.channels'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('channels.0.removalDate', '2026-11-10')
            ->where('channels.0.ota.hotelId', '777001')
            ->where('channels.0.mappings.0.otaRoomCode', 'ROOM9'));
});

test('a booking is one row with its newest message, and links to the reservation unless the hotel uses only the Channel Manager', function () {
    $setup = channelManagerSetup();
    fakeChannexAck();
    app(IngestChannelBooking::class)(storeChannelRevision($setup, ['payment_collect' => 'ota', 'ota_name' => 'BookingCom']));
    app(IngestChannelBooking::class)(storeChannelRevision($setup, ['status' => 'cancelled', 'payment_collect' => 'ota', 'ota_name' => 'BookingCom']));
    $reservation = $setup['property']->reservations()->sole();

    $this->actingAs($setup['user'])->get(route('channel-manager.bookings', $setup['property']->code))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings.data', 1)
            ->where('bookings.data.0.status.label', 'Cancelled')
            ->where('bookings.data.0.bookingCode', 'BDC-9996013801')
            ->where('bookings.data.0.guest', 'Aina Rahman')
            ->where('bookings.data.0.channel', 'Booking.com')
            ->where('bookings.data.0.collectedBy', 'The OTA')
            ->where('bookings.data.0.reservationUrl', route('reservations.show', [$setup['property'], $reservation], absolute: false))
            ->where('bookings.data.0.rooms.0.name', $setup['roomType']->name)
            ->where('bookings.data.0.bookedAt', fn (string $bookedAt): bool => $bookedAt === ChannelBookingRevision::query()->oldest('id')->first()->created_at->toIso8601String())
            ->has('bookings.data.0.revisions', 2));

    $setup['property']->update(['product' => 'channel_manager_only']);
    $this->get(route('channel-manager.bookings', $setup['property']->code))
        ->assertInertia(fn (Assert $page) => $page->where('bookings.data.0.reservationUrl', null));
});

test('a booking shows the OTA deals it was sold with, and never a Trip.com rate name', function () {
    $setup = channelManagerSetup();
    storeChannelRevision($setup, ['ota_name' => 'BookingCom', 'rooms' => [
        channelRevisionRoom(['meta' => ['promotion' => ['id' => '', 'title' => 'Late Escape Deal']]]),
        channelRevisionRoom(['meta' => ['promotion' => ['id' => '', 'title' => 'Late Escape Deal']]]),
    ]]);
    storeChannelRevision($setup, ['ota_name' => 'Agoda', 'booking_id' => 'booking-2', 'rooms' => [channelRevisionRoom(['meta' => ['promotion_code' => 'Weekly Promotion 10%']])]]);
    storeChannelRevision($setup, ['ota_name' => 'CTrip', 'booking_id' => 'booking-3', 'rooms' => [channelRevisionRoom(['meta' => ['promotion_code' => 'Room only']])]]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.bookings'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.data.0.promotions', [])
            ->where('bookings.data.1.promotions', ['Weekly Promotion 10%'])
            ->where('bookings.data.2.promotions', ['Late Escape Deal']));
});

test('a booking shows the OTA commission, arrival time, add-ons and taxes it was sent with', function () {
    $setup = channelManagerSetup();
    storeChannelRevision($setup, [
        'ota_commission' => '30.98',
        'arrival_hour' => '14:00',
        'services' => [['name' => 'Parking', 'persons' => 1, 'nights' => 2, 'total_price' => '20.00']],
        'rooms' => [channelRevisionRoom(['taxes' => [['name' => 'VAT (8%)', 'total_price' => '16.52', 'is_inclusive' => false, 'type' => 'tax']]])],
    ]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.bookings'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.data.0.otaCommission', '30.98')
            ->where('bookings.data.0.arrivalTime', '14:00')
            ->where('bookings.data.0.services.0', ['name' => 'Parking', 'persons' => 1, 'nights' => 2, 'total' => '20.00'])
            ->where('bookings.data.0.taxes.0', ['name' => 'VAT (8%)', 'total' => '16.52', 'included' => false, 'collectedByOta' => false]));
});

test('a booking that is not saved shows to admins with Retry, and not to the hotel', function () {
    $setup = channelManagerSetup();
    storeChannelRevision($setup)->update(['error' => 'No rate plan']);

    $this->actingAs($setup['user'])->get(route('channel-manager.bookings', $setup['property']->code))
        ->assertInertia(fn (Assert $page) => $page->has('bookings.data', 0));

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.bookings', ['status' => 'not_saved']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.data.0.status.label', 'Not saved')
            ->where('bookings.data.0.error', 'No rate plan')
            ->where('bookings.data.0.retry', true)
            ->where('bookings.data.0.reservationUrl', null));
});

test('bookings are found by number, guest and channel', function (array $query, int $found) {
    $setup = channelManagerSetup();
    storeChannelRevision($setup)->update(['processed_at' => now()]);

    $this->actingAs($setup['user'])->get(route('channel-manager.bookings', [$setup['property']->code, ...$query]))
        ->assertInertia(fn (Assert $page) => $page->has('bookings.data', $found));
})->with([
    'number' => [['search' => '9996013801'], 1],
    'guest' => [['search' => 'aina rah'], 1],
    'a wildcard is text' => [['search' => '%'], 0],
    'channel' => [['channel' => 'Booking.com'], 1],
    'other channel' => [['channel' => 'Agoda'], 0],
    'other status' => [['status' => 'cancelled'], 0],
]);

test('bookings are found by arrival or by the day they were booked, in Malaysia time', function (array $query, int $found) {
    $setup = channelManagerSetup();
    storeChannelRevision($setup)->update(['processed_at' => now()]);
    // Booked at 01:00 on 14 October in Malaysia, still the 13th in UTC.
    storeChannelRevision($setup, ['booking_id' => 'booking-2', 'unique_id' => 'BDC-2', 'arrival_date' => '2026-11-05', 'departure_date' => '2026-11-07'])
        ->update(['processed_at' => now(), 'created_at' => '2026-10-13 17:00:00']);

    $this->actingAs($setup['user'])->get(route('channel-manager.bookings', [$setup['property']->code, ...$query]))
        ->assertInertia(fn (Assert $page) => $page->has('bookings.data', $found));
})->with([
    'arrival on one day' => [['from' => '2026-10-20', 'to' => '2026-10-20'], 1],
    'arrival from a day on' => [['from' => '2026-10-21'], 1],
    'booked on the 14th' => [['date' => 'booked', 'from' => '2026-10-14', 'to' => '2026-10-14'], 2],
    'booked on the 13th' => [['date' => 'booked', 'from' => '2026-10-13', 'to' => '2026-10-13'], 0],
]);

test('a booking date range that ends before it starts is refused', function () {
    $setup = channelManagerSetup();

    $this->actingAs($setup['user'])->get(route('channel-manager.bookings', [$setup['property']->code, 'from' => '2026-10-20', 'to' => '2026-10-19']))
        ->assertSessionHasErrors('to');
});

test('the inventory grid shows what estatell sends and marks what the channels hold differently', function () {
    $setup = channelManagerSetup();
    $dates = $available = $rates = [];
    $this->actingAs(User::factory()->admin()->create());
    $url = route('admin.channel-manager.inventory', ['property' => $setup['property']->code, 'from' => '2026-10-20']);
    $this->get($url)->assertInertia(function (Assert $page) use (&$dates, &$available, &$rates) {
        $grid = $page->toArray()['props']['grid'];
        [$dates, $available, $rates] = [$grid['dates'], $grid['rooms'][0]['available'], array_column($grid['rooms'][0]['plans'][0]['days'], 'rate')];
        $page->where('grid.from', '2026-10-20')->has('grid.dates', 14)->missing('check');
    });
    $day = ['stop_sell' => false, 'stop_sell_manual' => false, 'closed_to_arrival' => false, 'closed_to_departure' => false, 'min_stay_arrival' => 1, 'max_stay' => 0];
    fakeChannelInventory(
        [...array_combine($dates, $available), '2026-10-20' => $available[0] + 3],
        [
            ...array_map(fn (?string $rate): array => [...$day, 'rate' => $rate, 'stop_sell' => $rate === null, 'stop_sell_manual' => $rate === null], array_combine($dates, $rates)),
            '2026-10-20' => [...$day, 'rate' => '1.00'],
            // Channex reads a sold-out day as stopped, though we sent it open: not a difference.
            $dates[1] => [...$day, 'rate' => $rates[1], 'stop_sell' => true, 'stop_sell_manual' => $rates[1] === null],
        ],
    );
    $room = $setup['roomType']->id;
    $plan = $setup['plan']->id;

    $this->get($url)->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
        ->where('check.ok', true)
        ->where('check.differences', [
            ['key' => "{$room}:0:2026-10-20:available", 'theirs' => (string) ($available[0] + 3)],
            ['key' => "{$room}:{$plan}:2026-10-20:rate", 'theirs' => '1.00'],
        ])));
    Http::assertSentCount(2);
});

test('the inventory says so when the channel manager cannot be read', function () {
    $setup = channelManagerSetup();
    Http::fake(['*' => Http::response(['errors' => ['code' => 'forbidden']], 403)]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.inventory', ['property' => $setup['property']->code]))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('check.ok', false)->where('check.differences', [])));
});

test('the inventory never says the channels match when the channel manager holds nothing', function () {
    $setup = channelManagerSetup();
    Http::fake(['*/availability?*' => Http::response(['data' => []]), '*/restrictions?*' => Http::response(['data' => []])]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.inventory', ['property' => $setup['property']->code]))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('check.ok', false)->where('check.differences', [])));
});

test('the inventory marks a room and a price the channel manager does not hold', function () {
    $setup = channelManagerSetup();
    Http::fake(['*/availability?*' => Http::response(['data' => ['another-room' => ['2026-10-20' => 1]]]), '*/restrictions?*' => Http::response(['data' => []])]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.channel-manager.inventory', ['property' => $setup['property']->code, 'from' => '2026-10-20']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('check.ok', true)
            ->where('check.differences', fn ($differences): bool => collect($differences)->where('theirs', 'Missing')->pluck('key')
                ->intersect(["{$setup['roomType']->id}:0:2026-10-20:available", "{$setup['roomType']->id}:{$setup['plan']->id}:2026-10-20:rate"])->count() === 2)));
});

test('each rate plan row of the inventory lists the channels it is mapped to', function () {
    $setup = channelManagerSetup();
    fakeChannelInventory();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.channel-manager.inventory', ['property' => $setup['property']->code]))
        ->assertInertia(fn (Assert $page) => $page->where('grid.rooms.0.plans.0.channels', [
            ['connectionId' => $setup['connection']->id, 'name' => 'Agoda', 'occupancy' => 2, 'isLive' => true],
        ]));
});

test('the inventory never starts before today', function () {
    $setup = channelManagerSetup();

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.inventory', ['property' => $setup['property']->code, 'from' => '2026-01-01']))
        ->assertInertia(fn (Assert $page) => $page->where('grid.from', '2026-10-14'));
});

test('the admin activity page shows a refused update with its error', function () {
    $setup = channelManagerSetup();
    ChannelAriChange::factory()->create(['channel_property_id' => $setup['channelProperty']->id, 'room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id, 'kind' => 'rates', 'sent_at' => null, 'last_error' => 'Refused by the provider', 'attempts' => 1]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.channel-manager.activity', ['status' => 'refused']))
        ->assertInertia(fn (Assert $page) => $page->where('updates.data.0.status.label', 'Refused')->where('updates.data.0.error', 'Refused by the provider'));
});

test('the admin activity page finds updates and alerts by text and by the day they were made', function () {
    $setup = channelManagerSetup();
    $change = fn (string $date, array $attributes = []) => ChannelAriChange::factory()->create(['channel_property_id' => $setup['channelProperty']->id, 'room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id, 'kind' => 'rates', 'created_at' => $date, ...$attributes]);
    $old = $change('2026-10-01 04:00');
    $refused = $change('2026-10-13 04:00', ['sent_at' => null, 'last_error' => 'Rate plan not found', 'task_id' => 'task-42']);
    ChannelAlert::factory()->create(['channel_property_id' => $setup['channelProperty']->id, 'event' => ChannelAlertEvent::SyncError, 'created_at' => '2026-10-01 04:00']);
    $this->actingAs(User::factory()->admin()->create());
    $ids = fn (array $query): array => array_column($this->get(route('admin.channel-manager.activity', $query))->inertiaProps('updates.data'), 'id');

    expect($ids(['search' => 'not found']))->toBe([$refused->id])
        ->and($ids(['search' => 'TASK-42']))->toBe([$refused->id])
        ->and($ids(['search' => $setup['roomType']->name]))->toBe([$refused->id, $old->id])
        ->and($ids(['from' => '2026-10-10', 'to' => '2026-10-14']))->toBe([$refused->id])
        ->and($ids(['to' => '2026-10-05']))->toBe([$old->id]);

    $this->get(route('admin.channel-manager.activity', ['from' => '2026-10-10']))->assertInertia(fn (Assert $page) => $page->has('alerts', 0));
    $this->get(route('admin.channel-manager.activity', ['from' => '2026-10-14', 'to' => '2026-10-01']))->assertSessionHasErrors('to');
});
