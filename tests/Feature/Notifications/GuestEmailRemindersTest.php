<?php

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Actions\Notifications\SendGuestEmail;
use App\Actions\Notifications\SendGuestEmailReminders;
use App\Enums\DefaultRoleEnum;
use App\Enums\GuestEmail;
use App\Enums\GuestEmailReminderOutcome;
use App\Enums\GuestEmailSkipReason;
use App\Enums\PermissionEnum;
use App\Enums\SystemTransactionCode;
use App\Models\BookingHold;
use App\Models\GuestEmailReminderRun;
use App\Models\Property;
use App\Models\PropertyEmailSetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use App\Models\User;
use App\Notifications\GuestPaymentReminder;
use App\Notifications\PreArrivalInformation;
use App\Services\BookingEngine\BookingManageLink;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/**
 * 10:30 hotel time (Asia/Kuala_Lumpur) on 14 Oct: past the Pre-arrival target for 16 Oct arrivals (10:00) and the
 * Payment reminder target for 28 Oct arrivals (09:00).
 */
const REMINDER_NOW = '2026-10-14 02:30:00';

/**
 * @return array{0: User, 1: Property}
 */
function reminderSetup(): array
{
    [$owner, $property] = reportSetup(DefaultRoleEnum::Owner);
    $property->forceFill(['name' => 'Kopi Lane Inn', 'contact_phone' => '+60 88 123 456'])->save();
    TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $property->id]);

    return [$owner, $property];
}

/**
 * A booking made on 1 Sep with one stay of two nights from `$arrival`, each night at `$amount`, and a booker with an email.
 *
 * @param  array<string, mixed>  $attributes
 */
function guestReminderBooking(Property $property, string $arrival, string $amount = '100.00', array $attributes = [], ?Reservation $reservation = null): Reservation
{
    $reservation ??= Reservation::factory()->create(['property_id' => $property->id, ...$attributes]);
    $reservation->forceFill(['created_at' => '2026-09-01 00:00:00'])->save();
    $reservation->booker->forceFill(['full_name' => 'Ali Hassan', 'email' => 'ali@gmail.com'])->save();
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
        'arrival_date' => $arrival,
        'departure_date' => CarbonImmutable::parse($arrival)->addDays(2)->toDateString(),
    ]);
    UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['base_amount' => $amount, 'amount' => $amount]);

    return $reservation;
}

function sendReminders(string $at = REMINDER_NOW): int
{
    return app(SendGuestEmailReminders::class)(CarbonImmutable::parse($at, 'UTC'));
}

beforeEach(fn () => Notification::fake());

it('sends Pre-arrival information two days before arrival, once, with the Manage booking button of a website booking', function () {
    [, $property] = reminderSetup();
    $reservation = guestReminderBooking($property, '2026-10-16');
    BookingHold::factory()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);

    expect(sendReminders())->toBe(1)
        ->and(sendReminders('2026-10-14 03:00:00'))->toBe(0);

    Notification::assertSentOnDemandTimes(PreArrivalInformation::class, 1);
    Notification::assertSentOnDemand(PreArrivalInformation::class, function (PreArrivalInformation $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $html = (string) $mail->toMail($notifiable)->render();

        return $notifiable->routes['mail'] === 'ali@gmail.com'
            && $mail->subject === 'See you soon at Kopi Lane Inn'
            && str_contains($html, 'Hello Ali,')
            && str_contains($html, 'Manage booking');
    });
    expect(GuestEmailReminderRun::query()->sole())
        ->email->toBe(GuestEmail::PreArrival)
        ->target_date->toDateString()->toBe('2026-10-14')
        ->outcome->toBe(GuestEmailReminderOutcome::Sent)
        ->guest_email_send_id->not->toBeNull();
});

it('leaves out the Manage booking button for a booking staff made', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-16');

    sendReminders();

    Notification::assertSentOnDemand(PreArrivalInformation::class, fn (PreArrivalInformation $mail): bool => $mail->manageUrl === null);
});

it('sends the Payment reminder 14 days before arrival with the balance due', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-28');

    expect(sendReminders())->toBe(1);

    Notification::assertSentOnDemand(GuestPaymentReminder::class, fn (GuestPaymentReminder $mail): bool => str_starts_with($mail->balance, 'MYR ')
        && $mail->balance !== 'MYR 0.00'
        && str_contains(implode(' ', $mail->paragraphs), $mail->balance));
});

it('skips the Payment reminder when nothing is due', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-28', '0.00');

    expect(sendReminders())->toBe(0)
        ->and(GuestEmailReminderRun::query()->sole())
        ->outcome->toBe(GuestEmailReminderOutcome::Skipped)
        ->skip_reason->toBe(GuestEmailSkipReason::Paid);
    Notification::assertNothingSent();
});

it('sends no Payment reminder for an OTA booking or one a company pays', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-28', reservation: Reservation::factory()->ota()->create(['property_id' => $property->id]));
    guestReminderBooking($property, '2026-10-28', reservation: Reservation::factory()->company()->create(['property_id' => $property->id]));

    expect(sendReminders())->toBe(0)
        ->and(GuestEmailReminderRun::query()->count())->toBe(0);
});

it('reports an error before the send, carries on with the next booking and tries it again on the next run', function () {
    [, $property] = reminderSetup();
    $broken = guestReminderBooking($property, '2026-10-16');
    $other = guestReminderBooking($property, '2026-10-16');
    Exceptions::fake();
    // Only the broken booking has a website hold, so only it reads the Manage booking link.
    BookingHold::factory()->create(['property_id' => $property->id, 'reservation_id' => $broken->id]);
    $this->mock(BookingManageLink::class)->shouldReceive('url')->andThrow(new RuntimeException('Link failed'));

    expect(sendReminders())->toBe(1)
        ->and(GuestEmailReminderRun::query()->sole()->reservation_id)->toBe($other->id);
    Exceptions::assertReported(RuntimeException::class);

    $this->mock(BookingManageLink::class)->shouldReceive('url')->andReturn('https://book.test/manage');

    expect(sendReminders('2026-10-14 02:45:00'))->toBe(1)
        ->and(GuestEmailReminderRun::query()->where('reservation_id', $broken->id)->sole()->outcome)->toBe(GuestEmailReminderOutcome::Sent);
});

it('does not try a reminder again once its send has started', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-16');
    Exceptions::fake();
    $this->mock(SendGuestEmail::class)->shouldReceive('__invoke')->andThrow(new RuntimeException('Queue down'));

    expect(sendReminders())->toBe(0)
        ->and(sendReminders('2026-10-14 02:45:00'))->toBe(0)
        ->and(GuestEmailReminderRun::query()->sole()->outcome)->toBeNull();
    Exceptions::assertReported(RuntimeException::class);
});

it('records a turned-off reminder, so turning it back on does not send for a target already past', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-16');
    PropertyEmailSetting::factory()->for($property)->create(['pre_arrival_enabled' => false]);

    sendReminders();
    $property->emailSetting->update(['pre_arrival_enabled' => true]);
    sendReminders('2026-10-14 03:00:00');

    expect(GuestEmailReminderRun::query()->sole()->skip_reason)->toBe(GuestEmailSkipReason::TurnedOff);
    Notification::assertNothingSent();
});

it('skips a reminder missed by more than a day and one with no booker email', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-16');
    $noEmail = guestReminderBooking($property, '2026-10-17');
    $noEmail->booker->forceFill(['email' => null])->save();

    // 10:30 on 15 Oct: the 16 Oct target (14 Oct 10:00) is 24.5 hours old; the 17 Oct target is due.
    sendReminders('2026-10-15 02:30:00');

    expect(GuestEmailReminderRun::query()->orderBy('target_date')->pluck('skip_reason')->all())
        ->toBe([GuestEmailSkipReason::TooLate, GuestEmailSkipReason::NoEmail]);
    Notification::assertNothingSent();
});

it('waits for the send window and sends nothing for a booking made after the target', function () {
    [, $property] = reminderSetup();
    guestReminderBooking($property, '2026-10-16');
    $late = guestReminderBooking($property, '2026-10-16');
    $late->forceFill(['created_at' => '2026-10-14 02:15:00'])->save();

    // 20:30 on 13 Oct, then 08:30 on 14 Oct: outside 09:00–20:00.
    expect(sendReminders('2026-10-13 12:30:00'))->toBe(0)
        ->and(sendReminders('2026-10-14 00:30:00'))->toBe(0)
        ->and(sendReminders())->toBe(1)
        ->and(GuestEmailReminderRun::query()->count())->toBe(1);
});

it('lists the reminders with their switches on Settings › Emails', function () {
    [$owner, $property] = reminderSetup();
    PropertyEmailSetting::factory()->for($property)->create(['payment_reminder_enabled' => false]);

    $this->actingAs($owner)
        ->get(route('settings.emails.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('emails', fn ($emails): bool => collect($emails)->pluck('reminder_enabled', 'value')->all() === [
                'thank_you' => null,
                'payment_reminder' => false,
                'pre_arrival' => true,
            ]));
});

it('turns a reminder off and logs it', function () {
    [$owner, $property] = reminderSetup();

    $this->actingAs($owner)
        ->put(route('settings.emails.reminder', [$property->code, 'pre_arrival']), ['enabled' => false])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($property->emailSetting()->sole()->pre_arrival_enabled)->toBeFalse()
        ->and(Activity::query()->where('event', 'guest_email.reminder_toggled')->sole())
        ->description->toBe('Turned off: Pre-arrival information');
});

it('refuses the switch for an email that is not a reminder, for staff without the permission and for another property', function () {
    [$owner, $property] = reminderSetup();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::ReservationsView])->create();

    $this->actingAs($owner)->put(route('settings.emails.reminder', [$property->code, 'thank_you']), ['enabled' => false])->assertNotFound();
    $this->actingAs($owner)->put(route('settings.emails.reminder', [Property::factory()->create()->code, 'pre_arrival']), ['enabled' => false])->assertNotFound();
    $this->actingAs($staff)->put(route('settings.emails.reminder', [$property->code, 'pre_arrival']), ['enabled' => false])->assertForbidden();
});
