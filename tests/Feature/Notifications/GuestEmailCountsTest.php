<?php

require_once __DIR__.'/../Support/GuestEmailHealth.php';

use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailBounceType;
use App\Enums\MailStatus;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;
use App\Services\Notifications\GuestEmailCounts;
use App\Services\Notifications\MillionSendDeliverability;
use App\Services\Notifications\SendingHealthSummaries;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function guestTeamMailer(): void
{
    config([
        'mail.guest_mailer' => 'millionsend_guests',
        'mail.mailers.millionsend_guests' => ['transport' => 'millionsend', 'api_key' => 'guest_key'],
        'services.millionsend.base_url' => 'https://mail.example.test',
    ]);
}

it('counts each month by recipient, with delivered, hard bounces and the content score', function () {
    $property = Property::factory()->create();
    healthSends($property, 2, ['recipient_count' => 2, 'content_score' => '9.0']);
    healthSends($property, 1, ['content_score' => '8.0'], ['status' => MailStatus::Complained]);
    healthSends($property, 1, [], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Permanent]);
    healthSends($property, 1, [], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Transient]);
    healthSends($property, 3, ['sent_at' => now()->subMonth()]);

    $counts = app(GuestEmailCounts::class)->forProperty($property);

    expect($counts->months)->toHaveCount(2)
        ->and($counts->months[0])
        ->month->toBe('2026-10')->label->toBe('Oct 2026')
        ->sent->toBe(7)->delivered->toBe(5)->bounced->toBe(1)->contentScore->toBe('8.7')
        ->and($counts->months[1])->month->toBe('2026-09')->sent->toBe(3)->contentScore->toBeNull();
});

it('leaves out skipped and failed sends, other properties and months past the last 12', function () {
    $property = Property::factory()->create();
    healthSends($property, 1);
    healthSends($property, 1, ['status' => GuestEmailSendStatus::Skipped]);
    healthSends($property, 1, ['status' => GuestEmailSendStatus::Failed]);
    healthSends($property, 1, ['sent_at' => now()->subMonths(12)]);
    healthSends(Property::factory()->create(), 1);

    expect(app(GuestEmailCounts::class)->forProperty($property)->months)
        ->toHaveCount(1)
        ->sequence(fn ($month) => $month->sent->toBe(1));
});

it('puts an email in the month of the property time zone', function () {
    $property = Property::factory()->create();
    PropertySetting::factory()->for($property)->create(['time_zone' => 'Asia/Kuala_Lumpur']);
    healthSends($property, 1, ['sent_at' => '2026-09-30 17:00:00']);

    expect(app(GuestEmailCounts::class)->forProperty($property->refresh())->months[0]->month)->toBe('2026-10');
});

it('splits each month into every email, most sent first and the rest with 0', function () {
    $property = Property::factory()->create();
    healthSends($property, 2, ['email' => GuestEmail::PaymentReminder]);
    healthSends($property, 1, ['email' => GuestEmail::ThankYou, 'recipient_count' => 3, 'content_score' => '8.0']);
    healthSends($property, 5, ['email' => GuestEmail::ThankYou, 'sent_at' => now()->subMonth()]);

    $months = app(GuestEmailCounts::class)->forProperty($property)->months;

    expect($months[0]->emails)->toHaveCount(count(GuestEmail::cases()))
        ->and($months[0]->emails[0])->email->toBe('thank_you')->label->toBe('Thank you')->sent->toBe(3)->contentScore->toBe('8.0')
        ->and($months[0]->emails[1])->label->toBe('Payment reminder')->sent->toBe(2)
        ->and($months[0]->emails[2])->email->toBe(GuestEmail::BookingConfirmation->value)->sent->toBe(0)->contentScore->toBeNull()
        ->and($months[1]->emails)->toHaveCount(count(GuestEmail::cases()))
        ->and($months[1]->emails[0])->sent->toBe(5);
});

it('shows the Emails tab to admins only', function () {
    $staff = User::factory()->create();
    healthSends($staff->property, 2);

    $this->actingAs($staff)->get(route('admin.properties.emails', $staff->property->code))->assertNotFound();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.properties.emails', $staff->property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/properties/show')
            ->where('tab', 'emails')
            ->where('emailCounts.months.0.sent', 2));
});

it('works out the list columns with the Sending health lines', function () {
    $warned = Property::factory()->create();
    healthSends($warned, 48, ['content_score' => '6.0']);
    healthSends($warned, 2, ['content_score' => '6.0'], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Permanent]);
    $fine = Property::factory()->create();
    healthSends($fine, 10, ['content_score' => '9.5']);
    $quiet = Property::factory()->create();

    $summaries = app(SendingHealthSummaries::class)->forProperties([
        $warned->id => $warned->code,
        $fine->id => $fine->code,
        $quiet->id => $quiet->code,
    ]);

    expect($summaries)->toHaveKeys([$warned->code, $fine->code])->not->toHaveKey($quiet->code)
        ->and($summaries[$warned->code])
        ->sent->toBe(50)->bouncedPercent->toBe('4.0')->bouncedWarning->toBeTrue()
        ->contentScore->toBe('6.0')->contentWarning->toBeTrue()
        ->and($summaries[$fine->code])
        ->bouncedPercent->toBe('0.0')->bouncedWarning->toBeFalse()
        ->contentScore->toBeNull()->contentWarning->toBeFalse();
});

it('sends the columns on the All tab only', function () {
    $property = Property::factory()->create();
    healthSends($property, 1);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.properties.index'))
        ->assertInertia(fn (Assert $page) => $page->where("emailHealth.{$property->code}.sent", 1));

    $this->actingAs($admin)
        ->get(route('admin.properties.index', ['filter' => ['status' => 'onboarding']]))
        ->assertInertia(fn (Assert $page) => $page->where('emailHealth', []));
});

it('shows the guest team score on the Guest emails settings tab and caches it', function () {
    guestTeamMailer();
    Http::fake(['mail.example.test/deliverability' => Http::response([
        'object' => 'deliverability', 'score' => 8.46, 'band' => 'good', 'content_score' => 9.1, 'outcome_score' => null,
        'complaint_rate' => 0, 'hard_bounce_rate' => 0.01, 'emails_sent' => 1200, 'scored_recipients' => 1200,
        'window_days' => 30, 'insufficient_outcome_data' => true, 'guardrail_status' => 'warning', 'score_version' => 1,
    ])]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.settings.emails'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/settings/edit')
            ->where('activeTab', 'emails')
            ->where('guestEmailTeam.reachable', true)
            ->where('guestEmailTeam.score', '8.5')
            ->where('guestEmailTeam.band.value', 'good')
            ->where('guestEmailTeam.contentScore', '9.1')
            ->where('guestEmailTeam.outcomeScore', null)
            ->where('guestEmailTeam.guardrail.value', 'warning')
            ->where('guestEmailTeam.emailsSent', 1200));

    $this->actingAs($admin)->get(route('admin.settings.emails'))->assertOk();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer guest_key'));
});

it('does not cache a failed call', function () {
    guestTeamMailer();
    Http::fake(['*' => Http::response(['name' => 'restricted_api_key'], 403)]);

    expect(app(MillionSendDeliverability::class)->forGuestTeam())->reachable->toBeFalse()
        ->and(Cache::has(MillionSendDeliverability::CACHE_KEY))->toBeFalse();
});

it('calls nothing while guest mail does not go through MillionSend', function () {
    Http::fake();

    expect(app(MillionSendDeliverability::class)->forGuestTeam())->toBeNull();
    Http::assertNothingSent();
});
