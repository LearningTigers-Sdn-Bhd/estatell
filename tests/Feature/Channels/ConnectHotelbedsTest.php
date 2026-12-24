<?php

use App\Actions\Channels\ConnectChannel;
use App\Enums\ChannelConnectionStatus;
use App\Features\ChannelManager;
use App\Models\ChannelConnection;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Models\PropertyOtaCredential;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ChannelStructure.php';

const HOTELBEDS_SETTINGS = ['user' => 'batik', 'password' => 'secret-pass', 'hotel_code' => '12345', 'contract_sequence' => 67890, 'incoming_office_code' => 5];

function hotelbedsProperty(): Property
{
    $property = channelProperty();
    channelSyncedProperty($property);
    Feature::for($property)->activate(ChannelManager::class);

    return $property->refresh();
}

function connectHotelbeds(Property $property, OtaChannel $ota, array $settings = HOTELBEDS_SETTINGS): ChannelActionResult
{
    return app(ConnectChannel::class)(User::factory()->admin()->create(), $property->channelProperty, $ota, $settings);
}

test('connecting tests and saves the chosen contract, with the password encrypted', function () {
    $property = hotelbedsProperty();
    fakeHotelbedsConnect();

    $result = connectHotelbeds($property, hotelbedsChannel(), [...HOTELBEDS_SETTINGS, 'contract_end_date' => '2099-01-01']);

    $contract = ['hotel_code' => '12345', 'contract_sequence' => 67890, 'incoming_office_code' => 5];
    $sent = ['user' => 'batik', 'password' => 'secret-pass', 'min_stay_type' => 'Arrival', 'update_rates' => true, ...$contract];
    expect($result->message)->toBe('Hotelbeds connected to hotel 12345.')
        ->and(channexBodies('POST', '/channels/test_connection'))->toBe([['channel' => 'Hotelbeds', 'settings' => $sent]]);

    $connection = ChannelConnection::query()->sole();
    expect($connection->status)->toBe(ChannelConnectionStatus::Draft)
        ->and($connection->settings)->toEqual(['user' => 'batik', 'min_stay_type' => 'Arrival', 'update_rates' => true, ...$contract])
        ->and($connection->secrets)->toBe(['password' => 'secret-pass'])
        ->and($connection->getRawOriginal('secrets'))->not->toContain('secret-pass');
});

test('a connection without a full contract is refused before the OTA is asked', function (array $missing) {
    $property = hotelbedsProperty();
    fakeHotelbedsConnect();

    $result = connectHotelbeds($property, hotelbedsChannel(), [...HOTELBEDS_SETTINGS, ...$missing]);

    expect($result->ok)->toBeFalse()
        ->and($result->message)->toBe('Choose a Hotelbeds contract first.')
        ->and(ChannelConnection::query()->count())->toBe(0)
        ->and(channexBodies('POST', '/channels/test_connection'))->toBe([]);
})->with([
    'no hotel' => [['hotel_code' => ' ']],
    'no contract number' => [['contract_sequence' => null]],
    'an office that is not a code' => [['incoming_office_code' => ['x']]],
]);

test('a refusal names the login and the contract, not a hotel ID, and saves nothing', function (bool $connectionOk, int $createStatus, string $message) {
    $property = hotelbedsProperty();
    fakeHotelbedsConnect($connectionOk, $createStatus);

    $result = connectHotelbeds($property, hotelbedsChannel());

    expect($result->ok)->toBeFalse()
        ->and($result->message)->toContain($message)
        ->and(ChannelConnection::query()->count())->toBe(0);
})->with([
    'the test fails' => [false, 201, 'check the login and the contract'],
    'the create is refused' => [true, 422, 'The contract may already be connected'],
]);

test('Get contracts answers with the contracts as JSON and saves nothing', function () {
    $property = hotelbedsProperty();
    fakeHotelbedsHotels([['id' => '12345', 'title' => 'Batik House', 'contracts' => [
        ['contract_name' => 'BAR', 'contract_sequence' => 67890, 'hotel_code' => '12345', 'incoming_office_code' => 5],
    ]]]);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->postJson(route('admin.properties.channels.contracts', [$property->code, hotelbedsChannel()]), ['settings' => ['user' => 'batik', 'password' => 'secret-pass']])
        ->assertOk()
        ->assertExactJson(['ok' => true, 'message' => 'Contracts fetched from Hotelbeds.', 'contracts' => [
            ['hotelName' => 'Batik House', 'contractName' => 'BAR', 'hotelCode' => '12345', 'contractSequence' => 67890, 'incomingOfficeCode' => 5],
        ]]);

    expect(ChannelConnection::query()->count())->toBe(0);
});

test('Get contracts gives the reason when there are none to choose', function () {
    $property = hotelbedsProperty();
    fakeHotelbedsHotels([]);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->postJson(route('admin.properties.channels.contracts', [$property->code, hotelbedsChannel()]), ['settings' => ['user' => 'batik', 'password' => null]])
        ->assertOk()
        ->assertExactJson(['ok' => false, 'message' => 'Enter the Hotelbeds username and password first.', 'contracts' => []]);
});

test('Get contracts is closed to staff, needs two-factor, and is 404 while the feature is off', function () {
    config(['estatell.support_require_two_factor' => true]);
    Http::preventStrayRequests();
    $property = hotelbedsProperty();
    $url = route('admin.properties.channels.contracts', [$property->code, hotelbedsChannel()]);
    $body = ['settings' => ['user' => 'batik', 'password' => 'secret-pass']];

    $this->actingAs(User::factory()->create())->postJson($url, $body)->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->postJson($url, $body)->assertForbidden();

    Feature::for($property)->deactivate(ChannelManager::class);
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->postJson($url, $body)->assertNotFound();
});

test('the Connect page asks for the login and a contract, and never fills in the saved login', function () {
    $property = hotelbedsProperty();
    $ota = hotelbedsChannel();
    PropertyOtaCredential::factory()->for($property)->create(['ota_channel_id' => $ota->id, 'property_code' => '12345', 'channel_name' => null]);
    fakeHotelbedsConnect();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->get(route('admin.properties.channels.connect', [$property->code, $ota]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('connect.usesContract', true)
            ->where('connect.fields.0.name', 'user')
            ->where('connect.fields.0.required', true)
            ->where('connect.fields.1.name', 'password')
            ->where('connect.fields.1.required', true)
            ->where('connect.values.user', null)
            ->where('connect.values.password', null)
            ->where('connect.values.update_rates', true));
});
