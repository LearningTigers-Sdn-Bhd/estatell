<?php

use App\Actions\Notifications\ClearMailTeamPause;
use App\Enums\MailBounceType;
use App\Enums\MailDeliverabilityEvent;
use App\Enums\MailStatus;
use App\Enums\MailTeam;
use App\Models\MailEvent;
use App\Models\User;
use App\Notifications\MailTeamDeliverabilityAlert;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

const MILLIONSEND_WEBHOOK_KEY = 'a-test-signing-key-of-some-length';

/**
 * Post a signed MillionSend webhook. `$signature` and `$timestamp` can be overridden to test bad requests.
 *
 * @param  array<string, mixed>  $payload
 */
function postMillionSendWebhook(array $payload, ?string $signature = null, ?int $timestamp = null, string $id = 'msg_1'): TestResponse
{
    config(['services.millionsend.webhook_secret' => 'whsec_'.base64_encode(MILLIONSEND_WEBHOOK_KEY)]);

    $body = json_encode($payload);
    $timestamp ??= now()->getTimestamp();
    $signature ??= 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", MILLIONSEND_WEBHOOK_KEY, true));

    return test()->call('POST', route('webhooks.millionsend'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => $id,
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $timestamp,
        'HTTP_WEBHOOK_SIGNATURE' => $signature,
    ], $body);
}

function millionSendEvent(string $type, string $emailId = 'prov-1'): array
{
    return ['type' => $type, 'created_at' => now()->toIso8601String(), 'data' => ['email_id' => $emailId]];
}

it('moves a sent row to delivered with a valid signature', function () {
    $event = MailEvent::factory()->create(['provider_message_id' => 'prov-1']);

    postMillionSendWebhook(millionSendEvent('email.delivered'))->assertOk();

    expect($event->refresh()->status)->toBe(MailStatus::Delivered);
});

it('records a bounce with its reason and type', function () {
    $event = MailEvent::factory()->create(['provider_message_id' => 'prov-1']);

    postMillionSendWebhook(['type' => 'email.bounced', 'data' => ['email_id' => 'prov-1', 'bounce' => ['message' => 'Mailbox full', 'type' => 'Transient']]])->assertOk();

    expect($event->refresh())->status->toBe(MailStatus::Bounced)->error->toBe('Mailbox full')->bounce_type->toBe(MailBounceType::Transient);
});

it('lets a delivered row become bounced or complained later', function (string $type, MailStatus $status) {
    $event = MailEvent::factory()->create(['provider_message_id' => 'prov-1', 'status' => MailStatus::Delivered]);

    postMillionSendWebhook(millionSendEvent($type))->assertOk();

    expect($event->refresh()->status)->toBe($status);
})->with([['email.bounced', MailStatus::Bounced], ['email.complained', MailStatus::Complained]]);

it('ignores repeated, late, unknown and unused events but still answers 200', function () {
    $bounced = MailEvent::factory()->create(['provider_message_id' => 'prov-1', 'status' => MailStatus::Bounced]);
    $sent = MailEvent::factory()->create(['provider_message_id' => 'prov-2']);

    postMillionSendWebhook(millionSendEvent('email.delivered'))->assertOk();
    postMillionSendWebhook(millionSendEvent('email.bounced'))->assertOk();
    postMillionSendWebhook(millionSendEvent('email.delivered', 'unknown-id'))->assertOk();
    postMillionSendWebhook(millionSendEvent('email.opened', 'prov-2'))->assertOk();
    postMillionSendWebhook(['type' => 'contact.created', 'data' => []])->assertOk();

    expect($bounced->refresh()->status)->toBe(MailStatus::Bounced)
        ->and($sent->refresh()->status)->toBe(MailStatus::Sent);
});

it('refuses a bad signature, a missing signature and a replay', function () {
    $event = MailEvent::factory()->create(['provider_message_id' => 'prov-1']);
    $payload = millionSendEvent('email.delivered');

    postMillionSendWebhook($payload, signature: 'v1,'.base64_encode('wrong'))->assertUnauthorized();
    postMillionSendWebhook($payload, signature: '')->assertUnauthorized();
    postMillionSendWebhook($payload, timestamp: now()->subMinutes(6)->getTimestamp())->assertUnauthorized();

    expect($event->refresh()->status)->toBe(MailStatus::Sent);
});

it('refuses every webhook when no secret is set', function () {
    $this->postJson(route('webhooks.millionsend'), millionSendEvent('email.delivered'))->assertUnauthorized();

    config(['services.millionsend.webhook_secret' => null]);

    $this->postJson(route('webhooks.millionsend'), millionSendEvent('email.delivered'))->assertUnauthorized();
});

it('accepts any matching signature while the key rotates', function () {
    $event = MailEvent::factory()->create(['provider_message_id' => 'prov-1']);
    $payload = millionSendEvent('email.delivered');
    $timestamp = now()->getTimestamp();
    $good = base64_encode(hash_hmac('sha256', "msg_1.{$timestamp}.".json_encode($payload), MILLIONSEND_WEBHOOK_KEY, true));

    postMillionSendWebhook($payload, signature: 'v1,'.base64_encode('old').' v1,'.$good, timestamp: $timestamp)->assertOk();

    expect($event->refresh()->status)->toBe(MailStatus::Delivered);
});

it('accepts a webhook signed by the guest team', function () {
    $event = MailEvent::factory()->create(['provider_message_id' => 'prov-1']);
    $guestKey = 'the-guest-team-signing-key';
    config(['services.millionsend.guests_webhook_secret' => 'whsec_'.base64_encode($guestKey)]);
    $payload = millionSendEvent('email.delivered');
    $timestamp = now()->getTimestamp();
    $signature = 'v1,'.base64_encode(hash_hmac('sha256', "msg_1.{$timestamp}.".json_encode($payload), $guestKey, true));

    postMillionSendWebhook($payload, signature: $signature, timestamp: $timestamp)->assertOk();

    expect($event->refresh()->status)->toBe(MailStatus::Delivered);
});

/**
 * A team-level deliverability webhook, as MillionSend sends it.
 *
 * @return array<string, mixed>
 */
function deliverabilityEvent(string $type): array
{
    return ['type' => $type, 'created_at' => now()->toIso8601String(), 'data' => [
        'metric' => 'hard_bounce_rate', 'rate' => 0.052, 'limit' => 0.05, 'window_days' => 7, 'dashboard_url' => 'https://mail.example.test/deliverability',
    ]];
}

it('records a guest team pause and tells admins once', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $guestKey = 'the-guest-team-signing-key';
    config(['services.millionsend.guests_webhook_secret' => 'whsec_'.base64_encode($guestKey)]);
    $payload = deliverabilityEvent('deliverability.paused');
    $timestamp = now()->getTimestamp();
    $signature = 'v1,'.base64_encode(hash_hmac('sha256', "msg_1.{$timestamp}.".json_encode($payload), $guestKey, true));

    postMillionSendWebhook($payload, signature: $signature, timestamp: $timestamp)->assertOk();
    postMillionSendWebhook($payload, signature: $signature, timestamp: $timestamp)->assertOk();

    expect(app(PlatformSettings::class)->current())
        ->guest_mail_paused_at->not->toBeNull()
        ->app_mail_paused_at->toBeNull();
    Notification::assertSentToTimes($admin, MailTeamDeliverabilityAlert::class, 1);
    Notification::assertSentTo($admin, fn (MailTeamDeliverabilityAlert $alert): bool => $alert->team === MailTeam::Guests
        && $alert->event === MailDeliverabilityEvent::Paused
        && $alert->metric === 'hard_bounce_rate'
        && $alert->rate === '0.052');
});

it('does not pause again when a pause an admin cleared is delivered again', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $payload = deliverabilityEvent('deliverability.paused');

    postMillionSendWebhook($payload, id: 'msg_p1')->assertOk();
    app(ClearMailTeamPause::class)($admin, MailTeam::App);
    postMillionSendWebhook($payload, id: 'msg_p1')->assertOk();

    expect(app(PlatformSettings::class)->current())->app_mail_paused_at->toBeNull();
    Notification::assertSentToTimes($admin, MailTeamDeliverabilityAlert::class, 1);
});

it('tells admins about an app team warning once per webhook id, with no pause', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();

    postMillionSendWebhook(deliverabilityEvent('deliverability.warning'), id: 'msg_w1')->assertOk();
    postMillionSendWebhook(deliverabilityEvent('deliverability.warning'), id: 'msg_w1')->assertOk();

    Notification::assertSentToTimes($admin, MailTeamDeliverabilityAlert::class, 1);
    Notification::assertSentTo($admin, fn (MailTeamDeliverabilityAlert $alert): bool => $alert->team === MailTeam::App && $alert->event === MailDeliverabilityEvent::Warning);
    expect(app(PlatformSettings::class)->current())->app_mail_paused_at->toBeNull();
});
