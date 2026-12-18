<?php

use App\Actions\Channels\PurgeChannelMessageText;
use App\Actions\Channels\SyncChannelMessages;
use App\Enums\ChannelMessageSender;
use App\Enums\PermissionEnum;
use App\Features\AiAssistant;
use App\Features\ChannelManager;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelMessage;
use App\Models\ChannelMessageThread;
use App\Models\ChannelProperty;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Notifications\ChannelGuestMessageReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ChannelBooking.php';

/** The channel booking setup with the Channel Manager on, the AI assistant off, and a front desk member who may reply. */
function otaMessagesSetup(): array
{
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    Feature::for($setup['property'])->deactivate(AiAssistant::class);
    $staff = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView, PermissionEnum::ChannelReply, PermissionEnum::ReservationsView])->create();

    return [...$setup, 'staff' => $staff];
}

/**
 * A guest chat as the channel manager lists it.
 *
 * @return array<string, mixed>
 */
function otaThread(array $overrides = []): array
{
    return [
        'id' => 'thread-1',
        'type' => 'message_thread',
        'attributes' => [
            'title' => 'Aina Rahman',
            'is_closed' => false,
            'provider' => 'BookingCom',
            'message_count' => 1,
            'last_message_received_at' => '2026-10-14T10:00:00.000000',
            ...($overrides['attributes'] ?? []),
        ],
        'relationships' => [
            'booking' => ['data' => ['id' => $overrides['booking'] ?? 'booking-1', 'type' => 'booking']],
            'property' => ['data' => ['id' => $overrides['property'] ?? 'prop-1', 'type' => 'property']],
        ],
        ...array_diff_key($overrides, array_flip(['attributes', 'booking', 'property'])),
    ];
}

/**
 * @param  list<array<string, mixed>>  $threads
 * @param  array<string, list<array<string, mixed>>>  $messages  The messages by thread id
 */
function fakeOtaMessages(array $threads, array $messages, int $status = 200): void
{
    Http::fake(function (Request $request) use ($threads, $messages, $status) {
        if ($status !== 200) {
            return Http::response(['errors' => ['code' => 'forbidden']], $status);
        }

        if (preg_match('#/message_threads/([^/?]+)/messages#', $request->url(), $match) === 1) {
            return $request->method() === 'POST'
                ? Http::response(['data' => ['id' => 'sent-1', 'type' => 'message', 'attributes' => ['message' => $request->data()['message']['message'], 'sender' => 'property', 'attachments' => [], 'inserted_at' => '2026-10-14T12:00:00.000000']]])
                : Http::response(['data' => array_map(fn (array $message): array => ['id' => $message['id'], 'type' => 'message', 'attributes' => $message], $messages[$match[1]] ?? []), 'meta' => ['page' => 1, 'limit' => 100, 'total' => 1]]);
        }

        if (preg_match('#/message_threads/([^/?]+)$#', $request->url(), $match) === 1) {
            return Http::response(['data' => collect($threads)->firstWhere('id', $match[1])]);
        }

        if (str_contains($request->url(), '/message_threads')) {
            return Http::response(['data' => $threads, 'meta' => ['page' => 1, 'limit' => 100, 'total' => count($threads)]]);
        }

        return Http::response(['data' => []]);
    });
}

/** @return array<string, mixed> */
function otaMessage(string $id, string $text, string $sender = 'guest', string $at = '2026-10-14T10:00:00.000000'): array
{
    return ['id' => $id, 'message' => $text, 'sender' => $sender, 'attachments' => [], 'inserted_at' => $at];
}

test('the poll saves a new Booking.com chat on the reservation, tells reply staff once, and skips Airbnb', function () {
    $setup = otaMessagesSetup();
    $reservation = Reservation::factory()->for($setup['property'])->create();
    ChannelBookingRevision::factory()->for($setup['channelProperty'])->create(['external_booking_id' => 'booking-1', 'reservation_id' => $reservation->id]);
    Notification::fake();
    fakeOtaMessages(
        [otaThread(), otaThread(['id' => 'thread-air', 'attributes' => ['provider' => 'AirBNB']])],
        ['thread-1' => [otaMessage('m-1', 'Can I check in early?')], 'thread-air' => [otaMessage('m-air', 'Hi')]],
    );

    expect(app(SyncChannelMessages::class)())->toBe(1);

    $thread = ChannelMessageThread::query()->sole();
    expect($thread->reservation_id)->toBe($reservation->id)
        ->and($thread->guest_name)->toBe('Aina Rahman')
        ->and($thread->last_sender)->toBe(ChannelMessageSender::Guest)
        ->and($thread->messages()->sole()->body)->toBe('Can I check in early?');
    Notification::assertSentTo($setup['staff'], ChannelGuestMessageReceived::class);
    Notification::assertSentTimes(ChannelGuestMessageReceived::class, 2);

    expect(app(SyncChannelMessages::class)())->toBe(0);
    Notification::assertSentTimes(ChannelGuestMessageReceived::class, 2);
});

test('guest messages older than a day are saved without a notification', function () {
    otaMessagesSetup();
    Notification::fake();
    fakeOtaMessages([otaThread()], ['thread-1' => [otaMessage('m-1', 'Old question', at: '2026-10-10T10:00:00.000000')]]);

    app(SyncChannelMessages::class)();

    expect(ChannelMessage::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

test('without the messages app the poll does nothing', function () {
    otaMessagesSetup();
    fakeOtaMessages([], [], status: 403);

    expect(app(SyncChannelMessages::class)())->toBe(0)
        ->and(ChannelMessageThread::query()->count())->toBe(0);
});

test('the OTA messages tab lists waiting chats with the AI assistant off, and needs the Channel Manager', function () {
    $setup = otaMessagesSetup();
    $waiting = ChannelMessageThread::factory()->for($setup['channelProperty'])->create();
    ChannelMessage::factory()->for($waiting, 'thread')->create(['body' => 'Is breakfast included?']);
    ChannelMessageThread::factory()->for($setup['channelProperty'])->create(['last_sender' => ChannelMessageSender::Property]);
    ChannelMessageThread::factory()->for(ChannelProperty::factory()->for(Property::factory()))->create();

    $this->actingAs($setup['staff'])->get(route('ai-chats.ota.index', [$setup['property'], 'thread' => $waiting->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ai-chats/ota')
            ->where('waitingCount', 1)
            ->has('threads.data', 1)
            ->where('threads.data.0.lastMessage', 'Is breakfast included?')
            ->where('selectedThread.canReply', true)
            ->where('selectedThread.messages.0.body', 'Is breakfast included?')
            ->where('chatInbox', ['ai' => false, 'ota' => true]));

    $this->actingAs($setup['staff'])->getJson(route('ai-chats.count', $setup['property']))
        ->assertExactJson(['handedOverCount' => 0, 'otaWaitingCount' => 1]);

    Feature::for($setup['property'])->deactivate(ChannelManager::class);
    $this->actingAs($setup['staff'])->get(route('ai-chats.ota.index', $setup['property']))->assertNotFound();
});

test('a reply goes to the guest through the channel manager and is saved with the staff member', function () {
    $setup = otaMessagesSetup();
    $thread = ChannelMessageThread::factory()->for($setup['channelProperty'])->create(['external_thread_id' => 'thread-1']);
    fakeOtaMessages([], []);

    $this->actingAs($setup['staff'])->post(route('ai-chats.ota.reply', [$setup['property'], $thread]), ['body' => 'Yes, from 11am.'])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/message_threads/thread-1/messages') && $request->data() === ['message' => ['message' => 'Yes, from 11am.']]);
    $message = $thread->messages()->sole();
    expect($message->sender)->toBe(ChannelMessageSender::Property)
        ->and($message->sent_by_user_id)->toBe($setup['staff']->id)
        ->and($thread->fresh()->last_sender)->toBe(ChannelMessageSender::Property);
});

test('a reply the OTA refuses saves nothing, and replying needs channel.reply on the own property', function () {
    $setup = otaMessagesSetup();
    $thread = ChannelMessageThread::factory()->for($setup['channelProperty'])->create();
    fakeOtaMessages([], [], status: 422);

    $this->actingAs($setup['staff'])->post(route('ai-chats.ota.reply', [$setup['property'], $thread]), ['body' => 'Hello'])
        ->assertInertiaFlash('toast.type', 'error');
    expect($thread->messages()->count())->toBe(0);

    $reader = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create();
    $this->actingAs($reader)->post(route('ai-chats.ota.reply', [$setup['property'], $thread]), ['body' => 'Hello'])->assertForbidden();

    $other = ChannelMessageThread::factory()->for(ChannelProperty::factory()->for(Property::factory()))->create();
    $this->actingAs($setup['staff'])->post(route('ai-chats.ota.reply', [$setup['property'], $other]), ['body' => 'Hello'])->assertNotFound();
});

test('chat text is deleted 90 days after the stay, and kept before', function () {
    $setup = otaMessagesSetup();
    $ended = Reservation::factory()->for($setup['property'])->create();
    ReservationUnit::factory()->for($ended)->create(['arrival_date' => '2026-07-01', 'departure_date' => '2026-07-10']);
    $upcoming = Reservation::factory()->for($setup['property'])->create();
    ReservationUnit::factory()->for($upcoming)->create(['arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22']);
    $staying = ChannelMessageThread::factory()->for($setup['channelProperty'])->create(['reservation_id' => $upcoming->id, 'last_message_at' => now()->subDays(120)]);
    ChannelMessage::factory()->for($staying, 'thread')->create();
    $old = ChannelMessageThread::factory()->for($setup['channelProperty'])->create(['reservation_id' => $ended->id]);
    ChannelMessage::factory()->for($old, 'thread')->create();
    $recent = ChannelMessageThread::factory()->for($setup['channelProperty'])->create(['reservation_id' => null, 'last_message_at' => now()->subDays(10)]);
    ChannelMessage::factory()->for($recent, 'thread')->create();

    expect(app(PurgeChannelMessageText::class)())->toBe(1);

    expect($old->fresh()->guest_name)->toBeNull()
        ->and($old->fresh()->text_purged_at)->not->toBeNull()
        ->and($old->messages()->sole()->body)->toBeNull()
        ->and($recent->messages()->sole()->body)->not->toBeNull()
        ->and($staying->messages()->sole()->body)->not->toBeNull()
        ->and(app(PurgeChannelMessageText::class)())->toBe(0);
});
