<?php

use App\Actions\Notifications\FetchEmailInsights;
use App\Actions\Notifications\LinkGuestEmailSend;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailStatus;
use App\Jobs\FetchEmailInsightsJob;
use App\Models\GuestEmailSend;
use App\Models\MailEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'mail.guest_mailer' => 'millionsend_guests',
        'mail.mailers.millionsend_guests' => ['transport' => 'millionsend', 'api_key' => 'guest_key'],
        'services.millionsend.base_url' => 'https://mail.example.test',
        'services.millionsend.api_key' => 'app_key',
    ]);
});

function scoredSend(?string $providerId = 'prov-1'): GuestEmailSend
{
    $event = MailEvent::factory()->create(['provider_message_id' => $providerId, 'status' => MailStatus::Sent]);

    return GuestEmailSend::factory()->linkedTo($event)->create();
}

it('queues the content score a minute after a guest email leaves', function () {
    Queue::fake();
    $send = GuestEmailSend::factory()->create(['status' => GuestEmailSendStatus::Queued]);
    $event = MailEvent::factory()->create(['provider_message_id' => 'prov-1', 'status' => MailStatus::Sent]);

    app(LinkGuestEmailSend::class)($send->id, $event);

    Queue::assertPushed(FetchEmailInsightsJob::class, fn (FetchEmailInsightsJob $job): bool => $job->guestEmailSendId === $send->id
        && $job->delay !== null);
});

it('queues nothing for a send MillionSend refused or one with no MillionSend id', function (MailStatus $status, ?string $providerId) {
    Queue::fake();
    $send = GuestEmailSend::factory()->create(['status' => GuestEmailSendStatus::Queued]);

    app(LinkGuestEmailSend::class)($send->id, MailEvent::factory()->create(['provider_message_id' => $providerId, 'status' => $status]));

    Queue::assertNothingPushed();
})->with([
    'refused' => [MailStatus::Failed, 'prov-1'],
    'no id' => [MailStatus::Sent, null],
]);

it('saves the content score and the promotion flag with the guest team key', function () {
    Http::fake(['mail.example.test/emails/prov-1/insights' => Http::response(['object' => 'email_insights', 'email_id' => 'prov-1', 'score' => 6.84, 'band' => 'needs_attention', 'marketing' => true, 'checks' => []])]);
    $send = scoredSend();

    app(FetchEmailInsights::class)($send->id);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer guest_key'));
    expect($send->fresh())->content_score->toBe('6.8')->marketing->toBeTrue();
});

it('throws on a failed call, so the job tries again, and leaves the score empty', function () {
    Http::fake(['*' => Http::response(['name' => 'not_found'], 404)]);
    $send = scoredSend();

    expect(fn () => app(FetchEmailInsights::class)($send->id))->toThrow(RequestException::class)
        ->and($send->fresh())->content_score->toBeNull()->marketing->toBeNull();
    expect((new FetchEmailInsightsJob($send->id))->tries)->toBe(3);
});

it('calls nothing for a send already scored, one with no MillionSend id, or when guest mail does not go through MillionSend', function () {
    Http::fake();
    $scored = scoredSend();
    $scored->forceFill(['content_score' => '9.5', 'marketing' => false])->save();

    app(FetchEmailInsights::class)($scored->id);
    app(FetchEmailInsights::class)(scoredSend(null)->id);
    config(['mail.guest_mailer' => 'log']);
    app(FetchEmailInsights::class)(scoredSend('prov-2')->id);

    Http::assertNothingSent();
});
