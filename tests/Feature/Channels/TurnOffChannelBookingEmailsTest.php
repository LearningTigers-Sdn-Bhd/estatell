<?php

use App\Models\ChannelConnection;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/ChannelStructure.php';

/** A connection whose settings at Channex are `$remote`. */
function emailConnection(array $remote, array $attributes = [], int $updateStatus = 200): ChannelConnection
{
    ['channelProperty' => $channelProperty] = channelAriSetup();
    Http::preventStrayRequests();
    Http::fake(['*/channels/channel-1' => fn ($request) => $request->method() === 'PUT'
        ? Http::response($updateStatus === 200 ? ['data' => ['id' => 'channel-1', 'attributes' => []]] : ['errors' => ['code' => 'validation_error']], $updateStatus)
        : Http::response(['data' => ['id' => 'channel-1', 'attributes' => ['settings' => $remote, 'rate_plans' => [['id' => 'm-1', 'rate_plan_id' => 'plan-1', 'settings' => []]]]]])]);

    return ChannelConnection::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => bookingChannel()->id,
        'external_channel_id' => 'channel-1',
        'settings' => ['hotel_id' => '5868189', 'send_email_notifications' => true, 'email' => 'reservations@seripagi.my'],
        ...$attributes,
    ]);
}

const EMAILS_ON = ['hotel_id' => '5868189', 'send_email_notifications' => true, 'email' => 'reservations@seripagi.my'];

test('it turns the emails off and keeps every other setting and the mapping', function () {
    $rule = ['rate' => [['increase_by_percent', '10']]];
    $connection = emailConnection([...EMAILS_ON, 'machine_account' => 'channex', 'derived_option' => $rule]);

    $this->artisan('channels:turn-off-booking-emails')->expectsOutputToContain('Turned emails off for 1.')->assertSuccessful();

    expect(channexBodies('PUT', '/channels/channel-1'))->toEqual([['channel' => ['settings' => ['hotel_id' => '5868189', 'send_email_notifications' => false, 'machine_account' => 'channex', 'derived_option' => $rule]]]])
        ->and($connection->refresh()->settings)->toEqual(['hotel_id' => '5868189', 'send_email_notifications' => false])
        ->and(Activity::query()->where('event', 'channel.booking_emails_off')->count())->toBe(1);
});

test('a dry run lists the connection and changes nothing', function () {
    $connection = emailConnection(EMAILS_ON);

    $this->artisan('channels:turn-off-booking-emails --dry-run')->expectsOutputToContain('Emails are on for 1. Dry run: nothing was changed.')->assertSuccessful();

    expect(channexBodies('PUT', '/channels/'))->toBe([])
        ->and($connection->refresh()->settings)->toEqual(EMAILS_ON)
        ->and(Activity::query()->where('event', 'channel.booking_emails_off')->exists())->toBeFalse();
});

test('a connection with the emails off is left alone', function () {
    emailConnection(['hotel_id' => '5868189', 'send_email_notifications' => false]);

    $this->artisan('channels:turn-off-booking-emails')->expectsOutputToContain('Turned emails off for 0.')->assertSuccessful();

    expect(channexBodies('PUT', '/channels/'))->toBe([]);
});

test('a password hidden at Channex is sent from ours', function () {
    emailConnection([...EMAILS_ON, 'password' => '******'], ['secrets' => ['password' => 'ota-key']]);

    $this->artisan('channels:turn-off-booking-emails')->assertSuccessful();

    expect(channexBodies('PUT', '/channels/channel-1')[0]['channel']['settings'])->toEqual(['hotel_id' => '5868189', 'send_email_notifications' => false, 'password' => 'ota-key']);
});

test('a hidden password we do not hold is never overwritten', function () {
    emailConnection([...EMAILS_ON, 'password' => '******']);

    $this->artisan('channels:turn-off-booking-emails')->expectsOutputToContain('1 failed.')->assertFailed();

    expect(channexBodies('PUT', '/channels/'))->toBe([]);
});

test('a refused update fails and keeps our settings', function () {
    $connection = emailConnection(EMAILS_ON, updateStatus: 422);

    $this->artisan('channels:turn-off-booking-emails')->expectsOutputToContain('1 failed.')->assertFailed();

    expect($connection->refresh()->settings)->toEqual(EMAILS_ON);
});
