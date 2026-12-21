<?php

use App\Data\Channels\ChannelAlertData;
use App\Enums\ChannelAlertEvent;
use App\Enums\PermissionEnum;
use App\Features\ChannelManager;
use App\Jobs\PullChannelRevisionsJob;
use App\Jobs\SyncChannelMessageThreadJob;
use App\Jobs\SyncChannelReviewJob;
use App\Models\ChannelAlert;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ChannelBooking.php';

/** Post a webhook signed the way Channex signs it. */
function postChannexWebhook($test, array $body, ?string $secret = 'whsec', ?int $timestamp = null)
{
    $raw = json_encode($body);
    $timestamp ??= now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.$raw, $secret ?? 'wrong');

    return $test->call('POST', route('webhooks.channex'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HMAC_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_HMAC_SIGNATURE_256' => $signature,
    ], $raw);
}

beforeEach(function () {
    config(['services.channex.webhook_secret' => 'whsec']);
});

test('a booking event pulls the feed for that property', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    Queue::fake();

    postChannexWebhook($this, ['event' => 'booking', 'property_id' => 'prop-1', 'payload' => ['booking_id' => 'b', 'revision_id' => 'r']])->assertOk();

    Queue::assertPushed(PullChannelRevisionsJob::class, fn (PullChannelRevisionsJob $job) => $job->channelPropertyId === $setup['channelProperty']->id);
});

test('a guest message event reads that chat, and a review event reads that review', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    Queue::fake();

    postChannexWebhook($this, ['event' => 'message', 'property_id' => 'prop-1', 'payload' => ['id' => 'm-1', 'message_thread_id' => 'thread-1', 'sender' => 'guest']])->assertOk();
    postChannexWebhook($this, ['event' => 'updated_review', 'property_id' => 'prop-1', 'payload' => ['id' => 'review-1', 'ota' => 'BookingCom']])->assertOk();

    Queue::assertPushed(SyncChannelMessageThreadJob::class, fn (SyncChannelMessageThreadJob $job): bool => $job->externalThreadId === 'thread-1' && $job->channelPropertyId === $setup['channelProperty']->id);
    Queue::assertPushed(SyncChannelReviewJob::class, fn (SyncChannelReviewJob $job): bool => $job->externalReviewId === 'review-1');
});

test('an alert event is kept once while it is open', function (string $event, ChannelAlertEvent $expected) {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $body = ['event' => $event, 'property_id' => 'prop-1', 'payload' => ['booking_id' => 'b-1', 'booking_revision_id' => 'rev-1', 'channel_name' => 'Agoda']];

    postChannexWebhook($this, $body)->assertOk();
    postChannexWebhook($this, $body)->assertOk();

    $alert = ChannelAlert::query()->sole();
    expect($alert->event)->toBe($expected)
        ->and($alert->channel_property_id)->toBe($setup['channelProperty']->id)
        ->and($alert->revision_id)->toBe('rev-1')
        ->and($alert->external_booking_id)->toBe('b-1')
        ->and($alert->resolved_at)->toBeNull();
})->with([
    ['non_acked_booking', ChannelAlertEvent::NonAckedBooking],
    ['booking_unmapped_room', ChannelAlertEvent::BookingUnmappedRoom],
    ['booking_unmapped_rate', ChannelAlertEvent::BookingUnmappedRate],
    ['sync_error', ChannelAlertEvent::SyncError],
    ['rate_error', ChannelAlertEvent::RateError],
]);

test('a wrong signature, an old timestamp or no secret is refused', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    Queue::fake();
    $body = ['event' => 'booking', 'property_id' => 'prop-1', 'payload' => []];

    postChannexWebhook($this, $body, secret: null)->assertUnauthorized();
    postChannexWebhook($this, $body, timestamp: now()->subMinutes(10)->timestamp)->assertUnauthorized();
    $this->postJson(route('webhooks.channex'), $body)->assertUnauthorized();
    config(['services.channex.webhook_secret' => null]);
    postChannexWebhook($this, $body)->assertUnauthorized();

    Queue::assertNothingPushed();
});

test('an unknown property or a property with the channel manager off is answered 200 and dropped', function () {
    $setup = channelBookingSetup();
    Queue::fake();

    postChannexWebhook($this, ['event' => 'booking', 'property_id' => 'prop-1', 'payload' => []])->assertOk();
    postChannexWebhook($this, ['event' => 'booking', 'property_id' => 'nope', 'payload' => []])->assertOk();
    postChannexWebhook($this, ['event' => 'sync_error', 'property_id' => 'prop-1', 'payload' => []])->assertOk();

    Queue::assertNothingPushed();
    expect(ChannelAlert::query()->count())->toBe(0);
});

test('an event kind we do not use is answered 200 and dropped', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    Queue::fake();

    postChannexWebhook($this, ['event' => 'message', 'property_id' => 'prop-1', 'payload' => []])->assertOk();

    Queue::assertNothingPushed();
    expect(ChannelAlert::query()->count())->toBe(0);
});

test('an unmatched room or rate tells reservation staff once, and other alerts tell nobody', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $staff = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReservationsManage])->create();
    $body = ['event' => 'booking_unmapped_room', 'property_id' => 'prop-1', 'payload' => ['booking_id' => 'b-1', 'booking_revision_id' => 'rev-1']];

    postChannexWebhook($this, $body)->assertOk();
    postChannexWebhook($this, $body)->assertOk();
    postChannexWebhook($this, ['event' => 'sync_error', 'property_id' => 'prop-1', 'payload' => ['revision_id' => 'rev-2']])->assertOk();

    $data = DatabaseNotification::query()->whereMorphedTo('notifiable', $staff)->sole()->data;
    expect($data['type'])->toBe('channel_booking_not_matched')
        ->and($data['title'])->toBe('OTA booking not saved')
        ->and($data['body'])->toStartWith('Booking b-1 has a room that is not linked');
});

test('a booking still not saved after 30 minutes tells reservation staff, and one only waiting to be acknowledged does not', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $staff = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReservationsManage])->create();
    storeChannelRevision($setup, ['id' => 'rev-saved'])->update(['processed_at' => now()]);

    postChannexWebhook($this, ['event' => 'non_acked_booking', 'property_id' => 'prop-1', 'payload' => ['booking_id' => 'b-1', 'booking_revision_id' => 'rev-lost']])->assertOk();
    postChannexWebhook($this, ['event' => 'non_acked_booking', 'property_id' => 'prop-1', 'payload' => ['booking_id' => 'b-2', 'booking_revision_id' => 'rev-saved']])->assertOk();

    $data = DatabaseNotification::query()->whereMorphedTo('notifiable', $staff)->sole()->data;
    expect($data['title'])->toBe('OTA booking not saved')
        ->and($data['body'])->toStartWith('Booking b-1 is still not saved after 30 minutes')
        ->and(ChannelAlert::query()->count())->toBe(2);
});

test('a sync error that repeats for one connection is kept once, and another error type is kept too', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $body = fn (string $type): array => ['event' => 'sync_error', 'property_id' => 'prop-1', 'payload' => ['channel_id' => 'channel-1', 'error_type' => $type]];

    postChannexWebhook($this, $body('unhandled_error'))->assertOk();
    postChannexWebhook($this, $body('unhandled_error'))->assertOk();
    postChannexWebhook($this, $body('other'))->assertOk();

    expect(ChannelAlert::query()->count())->toBe(2);
});

test('a deletion warning is kept once with the newest payload', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $body = fn (int $days): array => ['event' => 'channel_removal_warning', 'property_id' => 'prop-1', 'payload' => ['channel_id' => 'channel-1', 'channel_name' => 'Agoda', 'days_left' => $days, 'removal_date' => '2026-11-01']];

    postChannexWebhook($this, $body(7))->assertOk();
    postChannexWebhook($this, $body(1))->assertOk();

    $alert = ChannelAlert::query()->sole();
    expect($alert->event)->toBe(ChannelAlertEvent::ChannelRemovalWarning)
        ->and($alert->payload['days_left'])->toBe(1)
        ->and(ChannelAlertData::fromModel($alert)->detail)->toBe('Agoda is deleted on 2026-11-01 unless it is started again.');
});
