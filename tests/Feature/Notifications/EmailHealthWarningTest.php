<?php

require_once __DIR__.'/../Support/GuestEmailHealth.php';

use App\Actions\Notifications\CheckGuestEmailHealth;
use App\Enums\GuestEmail;
use App\Enums\MailBounceType;
use App\Enums\MailStatus;
use App\Enums\PermissionEnum;
use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Models\PropertyEmailSetting;
use App\Models\User;
use App\Notifications\EmailHealthWarning;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

/**
 * A live property with a staff member who manages settings and one who does not.
 *
 * @return array{0: Property, 1: User, 2: User}
 */
function healthProperty(): array
{
    $property = Property::factory()->create(['status' => PropertyStatus::Live, 'name' => 'Kopi Lane Inn']);
    $manager = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $frontDesk = User::factory()->for($property)->withPermissions([PermissionEnum::ReservationsView])->create();

    return [$property, $manager, $frontDesk];
}

it('warns staff who manage settings, naming each measure past its line', function () {
    [$property, $manager, $frontDesk] = healthProperty();
    healthSends($property, 48);
    healthSends($property, 2, ['recipient' => 'ali@gmial.com'], ['status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Permanent]);
    healthSends($property, 3, ['email' => GuestEmail::PaymentReminder, 'marketing' => true]);

    expect(app(CheckGuestEmailHealth::class)())->toBe(1);

    Notification::assertSentTo($manager, EmailHealthWarning::class, fn (EmailHealthWarning $warning): bool => $warning->findings === [
        '3.8% of guest emails bounced this week (2 of 53). Most bounces: gmial.com (2).',
        '3 Payment reminder emails looked like promotions.',
    ] && str_contains((string) $warning->toMail($manager)->render(), 'See sending health'));
    Notification::assertNotSentTo($frontDesk, EmailHealthWarning::class);
    expect($property->emailSetting()->sole()->warned_at)->not->toBeNull();
});

it('warns about one complaint', function () {
    [$property, $manager] = healthProperty();
    healthSends($property, 1, [], ['status' => MailStatus::Complained]);

    app(CheckGuestEmailHealth::class)();

    Notification::assertSentTo($manager, EmailHealthWarning::class, fn (EmailHealthWarning $warning): bool => $warning->findings === ['1 guest marked an email as spam this week.']);
});

it('stays quiet for healthy emails and for a property that is not live', function () {
    [$property] = healthProperty();
    healthSends($property, 30, ['content_score' => '9.2']);
    $onboarding = Property::factory()->create(['status' => PropertyStatus::Onboarding]);
    healthSends($onboarding, 1, [], ['status' => MailStatus::Complained]);

    expect(app(CheckGuestEmailHealth::class)())->toBe(0);
    Notification::assertNothingSent();
});

it('warns at most once a week', function () {
    [$property, $manager] = healthProperty();
    healthSends($property, 1, [], ['status' => MailStatus::Complained]);
    PropertyEmailSetting::factory()->for($property)->create(['warned_at' => now()->subDays(6)]);

    expect(app(CheckGuestEmailHealth::class)())->toBe(0);

    $this->travel(1)->days();
    healthSends($property, 1, [], ['status' => MailStatus::Complained]);

    expect(app(CheckGuestEmailHealth::class)())->toBe(1)
        ->and(app(CheckGuestEmailHealth::class)())->toBe(0);
    Notification::assertSentToTimes($manager, EmailHealthWarning::class, 1);
});
