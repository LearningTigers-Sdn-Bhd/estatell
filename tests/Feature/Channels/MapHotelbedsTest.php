<?php

use App\Actions\Channels\SaveChannelMapping;
use App\Enums\ChannelConnectionStatus;
use App\Features\ChannelManager;
use App\Models\ChannelConnection;
use App\Models\ChannelRatePlanMapping;
use App\Models\Property;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ChannelStructure.php';

const HOTELBEDS_DOUBLE = 'DBT-E10:::C3-E10';
const HOTELBEDS_FAMILY = 'FAM-ST:::C4-ST';

/**
 * A Hotelbeds draft connection with its contract, on a synced property with one rate plan.
 *
 * @return array{property: Property, connection: ChannelConnection, mapping: ChannelRatePlanMapping}
 */
function hotelbedsMapSetup(string $sellMode = 'per_room'): array
{
    ['property' => $property, 'channelProperty' => $channelProperty] = channelAriSetup(roomTypeAttributes: ['max_adults' => 3]);
    $mapping = $channelProperty->ratePlanMappings()->firstOrFail();
    $mapping->update(['sell_mode' => $sellMode]);
    $connection = ChannelConnection::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => hotelbedsChannel()->id,
        'external_channel_id' => 'channel-1',
        'settings' => ['user' => 'batik', 'hotel_code' => '12345', 'contract_sequence' => 67890, 'incoming_office_code' => 5],
        'secrets' => ['password' => 'secret-pass'],
    ]);
    Feature::for($property)->activate(ChannelManager::class);

    return ['property' => $property, 'connection' => $connection, 'mapping' => $mapping->refresh()];
}

/**
 * Answer the mapping calls in the shape of the Channex Hotelbeds guide: rooms in `room_id_dictionary`, `room_id` as the
 * only mapping param.
 *
 * @param  array<string, mixed>  $current  The connection as Channex holds it.
 */
function fakeHotelbedsMapping(array $current = [], int $updateStatus = 200, int $detailsStatus = 200): void
{
    Http::preventStrayRequests();
    Http::fake([
        '*/channels/adapter*' => Http::response(['data' => ['code' => 'Hotelbeds', 'params' => [], 'rate_params' => ['room_id' => ['position' => 0, 'type' => 'string', 'title' => 'RoomId']]]]),
        '*/channels/mapping_details' => Http::response($detailsStatus === 200 ? ['data' => ['room_id_dictionary' => ['values' => [
            ['id' => HOTELBEDS_DOUBLE, 'title' => 'Deluxe King', 'max_children' => 1, 'rates' => [['id' => 'BAR', 'title' => 'BAR', 'max_persons' => 3], ['id' => 'OFFER', 'title' => 'Offer', 'max_persons' => 3]]],
            ['id' => HOTELBEDS_FAMILY, 'title' => 'Family Room', 'max_children' => 2, 'rates' => [['id' => 'BAR', 'title' => 'BAR', 'max_persons' => 4]]],
        ]]]] : ['errors' => ['code' => 'bad_request']], $detailsStatus),
        '*/channels/*' => fn ($request) => $request->method() === 'PUT' && $updateStatus !== 200
            ? Http::response(['errors' => ['code' => 'validation_error']], $updateStatus)
            : Http::response(['data' => ['id' => 'channel-1', 'attributes' => $current]]),
    ]);
}

/**
 * @param  list<string>  $rooms
 */
function mapHotelbeds(ChannelConnection $connection, ChannelRatePlanMapping $mapping, array $rooms, int $occupancy = 3): ChannelActionResult
{
    return app(SaveChannelMapping::class)(User::factory()->admin()->create(), $connection->refresh(), array_map(
        fn (string $room): array => ['rate_plan_mapping_id' => $mapping->id, 'occupancy' => $occupancy, 'ota' => "{$room}|", 'is_primary' => true],
        $rooms,
    ));
}

test('the map page shows one line per room, with no rate and no guest count', function () {
    ['connection' => $connection, 'property' => $property] = hotelbedsMapSetup();
    fakeHotelbedsMapping();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->get(route('admin.properties.channels.connections.map', [$property->code, $connection]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('map.usesRates', false)
            ->where('map.usesPrimary', false)
            ->where('map.hotelId', '12345')
            ->has('map.rows', 2)
            ->where('map.rows.0.roomCode', HOTELBEDS_DOUBLE)
            ->where('map.rows.0.roomTitle', 'Deluxe King')
            ->where('map.rows.0.rateCode', '')
            ->where('map.rows.0.occupancy', null)
            ->where('map.rows.0.estatell', null)
            ->where('map.rows.1.roomCode', HOTELBEDS_FAMILY));

    expect(channexBodies('POST', '/channels/mapping_details')[0]['settings'])
        ->toEqual(['user' => 'batik', 'password' => 'secret-pass', 'hotel_code' => '12345', 'contract_sequence' => 67890, 'incoming_office_code' => 5]);
});

test('saving from the page sends the plan and the room only, keeps the contract, and shows again', function (string $sellMode) {
    ['connection' => $connection, 'property' => $property, 'mapping' => $mapping] = hotelbedsMapSetup($sellMode);
    fakeHotelbedsMapping(['settings' => ['contract_end_date' => '2027-12-31']]);
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());

    $this->put(route('admin.properties.channels.connections.update', [$property->code, $connection]), ['lines' => [
        ['rate_plan_mapping_id' => $mapping->id, 'occupancy' => 3, 'ota' => HOTELBEDS_DOUBLE.'|', 'is_primary' => true, 'rate_type' => null],
        ['rate_plan_mapping_id' => $mapping->id, 'occupancy' => 3, 'ota' => HOTELBEDS_FAMILY.'|', 'is_primary' => true, 'rate_type' => null],
    ]])->assertRedirect(route('admin.properties.channels', $property->code));

    $put = channexBodies('PUT', '/channels/channel-1')[0]['channel'];
    expect($put['rate_plans'])->toBe([
        ['rate_plan_id' => 'plan-1', 'settings' => ['room_id' => HOTELBEDS_DOUBLE]],
        ['rate_plan_id' => 'plan-1', 'settings' => ['room_id' => HOTELBEDS_FAMILY]],
    ])->and($put['settings'])->toEqual(['contract_end_date' => '2027-12-31', 'user' => 'batik', 'password' => 'secret-pass', 'hotel_code' => '12345', 'contract_sequence' => 67890, 'incoming_office_code' => 5])
        ->and($connection->refresh()->status)->toBe(ChannelConnectionStatus::Mapped)
        ->and($connection->otaMappings()->pluck('is_primary')->all())->toBe([null, null]);

    $this->get(route('admin.properties.channels.connections.map', [$property->code, $connection]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('map.rows.0.estatell', (string) $mapping->id)
            ->where('map.rows.1.estatell', (string) $mapping->id));
})->with(['per_room', 'per_person']);

test('a room mapped twice, or one Hotelbeds no longer has, is refused and nothing is sent', function (array $lines, string $message) {
    ['connection' => $connection, 'mapping' => $mapping] = hotelbedsMapSetup();
    fakeHotelbedsMapping();

    $result = app(SaveChannelMapping::class)(User::factory()->admin()->create(), $connection, array_map(
        fn (array $line): array => ['rate_plan_mapping_id' => $mapping->id, 'occupancy' => $line[1], 'ota' => $line[0]],
        $lines,
    ));

    expect($result->ok)->toBeFalse()
        ->and($result->message)->toContain($message)
        ->and($connection->otaMappings()->count())->toBe(0)
        ->and(channexBodies('PUT', '/channels/channel-1'))->toBe([]);
})->with([
    'twice, with different guest counts' => [[[HOTELBEDS_DOUBLE.'|', 2], [HOTELBEDS_DOUBLE.'|', 3]], 'mapped twice'],
    'a room that is gone' => [[['SGL-ST:::C1-ST|', 1]], 'no longer has a room or rate'],
    'a rate of a room' => [[[HOTELBEDS_DOUBLE.'|BAR', 3]], 'no longer has a room or rate'],
]);

test('a price rule set by hand at Channex stays on its own room', function () {
    ['connection' => $connection, 'mapping' => $mapping] = hotelbedsMapSetup();
    $rule = ['rate' => [['increase_by_percent', '10']]];
    fakeHotelbedsMapping(['rate_plans' => [['id' => 'm-1', 'rate_plan_id' => 'plan-1', 'settings' => ['room_id' => HOTELBEDS_FAMILY, 'derived_option' => $rule]]]]);

    mapHotelbeds($connection, $mapping, [HOTELBEDS_DOUBLE, HOTELBEDS_FAMILY]);

    expect(channexBodies('PUT', '/channels/channel-1')[0]['channel']['rate_plans'])->toBe([
        ['rate_plan_id' => 'plan-1', 'settings' => ['room_id' => HOTELBEDS_DOUBLE]],
        ['rate_plan_id' => 'plan-1', 'settings' => ['room_id' => HOTELBEDS_FAMILY, 'derived_option' => $rule]],
    ]);
});

test('a refusal speaks of rooms and the contract, and saves nothing', function (int $updateStatus, int $detailsStatus, string $message) {
    ['connection' => $connection, 'mapping' => $mapping] = hotelbedsMapSetup();
    fakeHotelbedsMapping(updateStatus: $updateStatus, detailsStatus: $detailsStatus);

    $result = mapHotelbeds($connection, $mapping, [HOTELBEDS_DOUBLE]);

    expect($result->ok)->toBeFalse()
        ->and($result->message)->toContain($message)
        ->and($connection->otaMappings()->count())->toBe(0);
})->with([
    'the rooms cannot be read' => [200, 422, 'Check the login and the contract'],
    'the mapping is refused' => [422, 200, 'Fetch the rooms again'],
]);
