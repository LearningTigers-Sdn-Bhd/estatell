<?php

use App\Models\OtaChannel;
use App\Services\Channels\ChannelContract;
use App\Services\Channels\ChannelContractList;
use App\Services\Channels\ChannelContractLoader;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Support/ChannelStructure.php';

function hotelbedsChannel(array $attributes = []): OtaChannel
{
    return OtaChannel::factory()->create(['code' => 'hotelbeds', 'name' => 'Hotelbeds', 'channex_code' => 'Hotelbeds', ...$attributes]);
}

/**
 * Answer `connection_details` with these hotels, in the shape of the Channex Hotelbeds guide.
 *
 * @param  list<array<string, mixed>>  $hotels
 */
function fakeHotelbedsHotels(array $hotels): void
{
    Http::preventStrayRequests();
    Http::fake(['*/channels/connection_details' => Http::response(['data' => ['type' => 'connection_details', 'attributes' => ['hotels' => $hotels]]])]);
}

function loadHotelbedsContracts(OtaChannel $ota, string $username = 'batik', string $password = 'secret-pass'): ChannelContractList
{
    return app(ChannelContractLoader::class)($ota, $username, $password);
}

test('a login returns every contract of every hotel it can use, with the codes unchanged', function () {
    fakeHotelbedsHotels([
        ['id' => '12345', 'title' => 'Batik House', 'contracts' => [
            ['contract_name' => 'Flexible | Standard-BAR', 'contract_sequence' => 67890, 'hotel_code' => '12345', 'incoming_office_code' => 5],
            ['contract_name' => 'Non refundable', 'contract_sequence' => 67891, 'hotel_code' => '12345', 'incoming_office_code' => 5],
        ]],
        ['id' => '222', 'title' => 'Seri Pagi Inn', 'contracts' => [
            ['contract_name' => 'BAR', 'contract_sequence' => 70000, 'hotel_code' => '222', 'incoming_office_code' => 9],
        ]],
    ]);

    $list = loadHotelbedsContracts(hotelbedsChannel(), ' batik ');

    expect($list->result->ok)->toBeTrue()
        ->and($list->contracts)->toEqual([
            new ChannelContract('Batik House', 'Flexible | Standard-BAR', '12345', 67890, 5),
            new ChannelContract('Batik House', 'Non refundable', '12345', 67891, 5),
            new ChannelContract('Seri Pagi Inn', 'BAR', '222', 70000, 9),
        ])
        ->and($list->contracts[0]->contractSequence)->toBe(67890);
    expect(channexBodies('POST', '/channels/connection_details'))->toBe([
        ['channel' => 'Hotelbeds', 'settings' => ['user' => 'batik', 'password' => 'secret-pass']],
    ]);
});

test('a login with nothing to connect is refused', function (array $hotels) {
    fakeHotelbedsHotels($hotels);

    $list = loadHotelbedsContracts(hotelbedsChannel());

    expect($list->result->ok)->toBeFalse()
        ->and($list->result->message)->toBe('This login has no Hotelbeds contracts yet. Ask Hotelbeds to add one.')
        ->and($list->contracts)->toBe([]);
})->with([
    'no hotels' => [[]],
    'a hotel with no contracts' => [[['id' => '12345', 'title' => 'Batik House', 'contracts' => []]]],
    'a contract with no number' => [[['id' => '12345', 'title' => 'Batik House', 'contracts' => [['contract_name' => 'BAR', 'hotel_code' => '12345', 'incoming_office_code' => 5]]]]],
]);

test('an empty username or password is refused before the OTA is asked', function (string $username, string $password) {
    fakeHotelbedsHotels([]);

    $list = loadHotelbedsContracts(hotelbedsChannel(), $username, $password);

    expect($list->result->ok)->toBeFalse()
        ->and($list->result->message)->toBe('Enter the Hotelbeds username and password first.');
    Http::assertNothingSent();
})->with([
    'no username' => ['  ', 'secret-pass'],
    'no password' => ['batik', ''],
]);

test('a channel that cannot be connected is refused before the OTA is asked', function (array $attributes) {
    fakeHotelbedsHotels([]);

    $list = loadHotelbedsContracts(hotelbedsChannel($attributes));

    expect($list->result->ok)->toBeFalse()
        ->and($list->result->message)->toContain('is not offered by the Channel Manager yet');
    Http::assertNothingSent();
})->with([
    'no adapter' => [['channex_code' => null]],
    'turned off' => [['is_active' => false]],
]);

test('a refused login says so and does not repeat the password', function () {
    Http::preventStrayRequests();
    Http::fake(['*/channels/connection_details' => fn (Request $request) => Http::response(['errors' => ['code' => 'validation_error', 'details' => $request->data()]], 422)]);

    $list = loadHotelbedsContracts(hotelbedsChannel());

    expect($list->result->ok)->toBeFalse()
        ->and($list->result->retryable)->toBeFalse()
        ->and($list->result->message)->toContain('Hotelbeds refused the login')->not->toContain('secret-pass')
        ->and($list->contracts)->toBe([]);
});

test('a busy channel manager is a failure that may pass by itself', function () {
    Http::preventStrayRequests();
    Http::fake(['*/channels/connection_details' => Http::response([], 503)]);

    $list = loadHotelbedsContracts(hotelbedsChannel());

    expect($list->result->ok)->toBeFalse()
        ->and($list->result->retryable)->toBeTrue();
});
