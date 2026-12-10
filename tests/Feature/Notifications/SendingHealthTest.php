<?php

use App\Enums\ContentScoreBand;
use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailBounceType;
use App\Enums\MailStatus;
use App\Models\GuestEmailSend;
use App\Models\MailEvent;
use App\Models\Property;
use App\Models\User;
use App\Services\Notifications\SendingHealth;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Guest emails sent by the property, each linked to a mail log row with the given delivery status.
 *
 * @param  array<string, mixed>  $send
 * @param  array<string, mixed>  $event
 */
function healthSends(Property $property, int $count, array $send = [], array $event = []): void
{
    for ($i = 0; $i < $count; $i++) {
        $mail = MailEvent::factory()->create(['property_id' => $property->id, 'status' => MailStatus::Delivered, ...$event]);
        GuestEmailSend::factory()->linkedTo($mail)->create(['property_id' => $property->id, ...$send]);
    }
}

it('works out the last 7 days of sent, bounced, complaints and the content score', function () {
    $property = Property::factory()->create();
    healthSends($property, 44, ['content_score' => '9.5']);
    healthSends($property, 2, ['recipient' => 'ali@Gmial.com', 'content_score' => '9.5'], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Permanent]);
    healthSends($property, 1, ['recipient' => 'sam@hotmal.com', 'content_score' => '9.5'], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Permanent]);
    healthSends($property, 2, ['content_score' => '9.5'], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Transient]);
    healthSends($property, 1, ['content_score' => '6.0'], ['status' => MailStatus::Complained]);

    $health = app(SendingHealth::class)->for($property);

    expect($health)
        ->sent->toBe(50)
        ->bounced->toBe(3)
        ->bouncedPercent->toBe('6.0')
        ->bouncedWarning->toBeTrue()
        ->complaints->toBe(1)
        ->complaintsWarning->toBeTrue()
        ->contentScore->toBe('9.4')
        ->contentWarning->toBeFalse()
        ->bounceDomains->toBe([['domain' => 'gmial.com', 'count' => 2], ['domain' => 'hotmal.com', 'count' => 1]])
        ->and($health->contentBand->value)->toBe(ContentScoreBand::Excellent->value)
        ->and($health->needsAttention())->toBeTrue();
});

it('counts only this property, sent emails and the last 7 days', function () {
    $property = Property::factory()->create();
    healthSends($property, 1);
    healthSends($property, 1, ['sent_at' => now()->subDays(8)]);
    healthSends($property, 1, ['status' => GuestEmailSendStatus::Skipped]);
    healthSends(Property::factory()->create(), 1);
    MailEvent::factory()->create(['property_id' => $property->id, 'status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Permanent]);

    expect(app(SendingHealth::class)->for($property))->sent->toBe(1)->bounced->toBe(0);
});

it('needs 20 emails for a content score and 50 to warn about bounces', function () {
    $property = Property::factory()->create();
    healthSends($property, 18, ['content_score' => '6.5']);
    healthSends($property, 1, [], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Permanent]);

    $few = app(SendingHealth::class)->for($property);

    healthSends($property, 1, ['content_score' => '6.5']);
    $enough = app(SendingHealth::class)->for($property);

    expect($few)->contentScore->toBeNull()->contentBand->toBeNull()->bouncedPercent->toBe('5.3')->bouncedWarning->toBeFalse()
        ->and($enough)->contentScore->toBe('6.5')->contentWarning->toBeTrue()
        ->and($enough->contentBand->value)->toBe(ContentScoreBand::NeedsAttention->value);
});

it('lists the emails that looked like promotions, most first', function () {
    $property = Property::factory()->create();
    healthSends($property, 3, ['email' => GuestEmail::PaymentReminder, 'marketing' => true]);
    healthSends($property, 1, ['email' => GuestEmail::ThankYou, 'marketing' => true]);
    healthSends($property, 2, ['email' => GuestEmail::ThankYou, 'marketing' => false]);

    expect(app(SendingHealth::class)->for($property)->promotions)->toBe([
        ['email' => 'payment_reminder', 'label' => 'Payment reminder', 'count' => 3],
        ['email' => 'thank_you', 'label' => 'Thank you', 'count' => 1],
    ]);
});

it('bands a content score as MillionSend does', function (string $score, ContentScoreBand $band) {
    expect(ContentScoreBand::fromScore($score))->toBe($band);
})->with([
    ['9.0', ContentScoreBand::Excellent],
    ['8.9', ContentScoreBand::Good],
    ['7.0', ContentScoreBand::Good],
    ['6.9', ContentScoreBand::NeedsAttention],
    ['5.0', ContentScoreBand::NeedsAttention],
    ['4.9', ContentScoreBand::AtRisk],
]);

it('shows sending health on the General tab', function () {
    $owner = User::factory()->owner()->create();
    healthSends($owner->property, 2);

    $this->actingAs($owner)
        ->get(route('settings.emails.general', $owner->property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/emails/general')
            ->where('health.days', 7)
            ->where('health.sent', 2)
            ->where('health.contentScore', null));
});
