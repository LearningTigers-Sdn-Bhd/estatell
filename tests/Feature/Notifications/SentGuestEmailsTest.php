<?php

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Notifications\LinkGuestEmailSend;
use App\Actions\Notifications\SendGuestEmail;
use App\Enums\DefaultRoleEnum;
use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendError;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailStatus;
use App\Enums\PermissionEnum;
use App\Models\Guest;
use App\Models\GuestEmailSend;
use App\Models\MailEvent;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\User;
use App\Navigation\ActivityLogNavigation;
use App\Notifications\ConciergeStayLink;
use App\Notifications\GuestEmailNotification;
use App\Notifications\StayCheckedOutThanks;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

function thankYou(): StayCheckedOutThanks
{
    return new StayCheckedOutThanks('Thank you for staying at Sand Bay', ['Hello Ali,'], 'Sand Bay', 'R-1001', '2026-10-12', '2026-10-14', null);
}

it('keeps a copy of a guest email, links its mail log row and logs it on the reservation', function () {
    [, $property] = reportSetup();
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);

    $send = app(SendGuestEmail::class)($property->id, $reservation, GuestEmail::ThankYou, ' ali@gmail.com ', thankYou());

    $event = MailEvent::query()->sole();
    expect($send->fresh())
        ->status->toBe(GuestEmailSendStatus::Sent)
        ->mail_event_id->toBe($event->id)
        ->recipient->toBe('ali@gmail.com')
        ->subject->toBe($event->subject)
        ->body_html->toContain('R-1001')
        ->and(Activity::query()->where('event', 'guest_email.sent')->sole())
        ->subject_id->toBe($reservation->id)
        ->description->toBe('Emailed the guest: Thank you');
});

it('skips an address that bounced before and sends nothing', function () {
    [, $property] = reportSetup();
    MailEvent::factory()->create(['recipient' => 'ali@gmial.com', 'status' => MailStatus::Bounced]);
    Event::fake([MessageSent::class]);

    $send = app(SendGuestEmail::class)($property->id, null, GuestEmail::ThankYou, 'ali@gmial.com', thankYou());

    expect($send)->status->toBe(GuestEmailSendStatus::Skipped)->error->toBe(GuestEmailSendError::AddressRefused);
    Event::assertNotDispatched(MessageSent::class);
    expect(Activity::query()->where('event', 'guest_email.sent')->exists())->toBeFalse();
});

it('masks the door PIN in the copy but sends it to the guest', function () {
    [, $property] = reportSetup();
    $sentBody = null;
    Event::listen(MessageSent::class, function (MessageSent $event) use (&$sentBody): void {
        $sentBody = $event->message->getHtmlBody();
    });

    $send = app(SendGuestEmail::class)($property->id, null, GuestEmail::ConciergeStayLink, 'ali@gmail.com', new ConciergeStayLink('Your stay at Sand Bay: your link', ['Hello Ali,'], 'Sand Bay', '2026-10-12', '2026-10-14', 'https://stay.test/x', '101', '482913', '14 Oct 2026, 2:00 PM'));

    expect($send->body_html)->not->toContain('482913')->toContain('••••')
        ->and($sentBody)->toContain('482913');
});

it('marks the copy failed when MillionSend refuses the send', function () {
    [, $property] = reportSetup();
    $send = GuestEmailSend::factory()->create(['property_id' => $property->id, 'status' => GuestEmailSendStatus::Queued]);
    $event = MailEvent::factory()->failed()->create();

    app(LinkGuestEmailSend::class)($send->id, $event);

    expect($send->fresh())->status->toBe(GuestEmailSendStatus::Failed)->error->toBe(GuestEmailSendError::SendingPaused);
});

it('marks the copy failed when the queue gives up on the send', function () {
    [, $property] = reportSetup();
    $send = GuestEmailSend::factory()->create(['property_id' => $property->id, 'status' => GuestEmailSendStatus::Queued]);
    $sent = GuestEmailSend::factory()->create(['property_id' => $property->id, 'status' => GuestEmailSendStatus::Sent]);
    $notification = thankYou();

    $notification->guestEmailSendId = $send->id;
    $notification->failed(new RuntimeException('MillionSend 500'));
    $notification->guestEmailSendId = $sent->id;
    $notification->failed(new RuntimeException('MillionSend 500'));

    expect($send->fresh())->status->toBe(GuestEmailSendStatus::Failed)->error->toBe(GuestEmailSendError::SendFailed)
        ->and($sent->fresh()->status)->toBe(GuestEmailSendStatus::Sent);
});

it('marks the copy failed and throws on when a mail sent at once fails', function () {
    [, $property] = reportSetup();
    // Sent at once (not queued), and throws only when it really sends: the copy is rendered first.
    $notification = new class extends GuestEmailNotification
    {
        public function via(object $notifiable): array
        {
            return ['mail'];
        }

        public function toMail(object $notifiable): MailMessage
        {
            throw_if($this->guestEmailSendId !== null, new RuntimeException('MillionSend 500'));

            return $this->guestMailMessage()->subject('Thank you')->line('Hello Ali,');
        }
    };

    expect(fn () => app(SendGuestEmail::class)($property->id, null, GuestEmail::ThankYou, 'ali@gmail.com', $notification))
        ->toThrow(RuntimeException::class);

    expect(GuestEmailSend::query()->sole())->status->toBe(GuestEmailSendStatus::Failed)->error->toBe(GuestEmailSendError::SendFailed);
});

it('shows the reservation emails on its Emails tab with the delivery status and the copy', function () {
    [$user, $property] = reportSetup();
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $delivered = GuestEmailSend::factory()->forReservation($reservation)
        ->linkedTo(MailEvent::factory()->create(['status' => MailStatus::Delivered]))
        ->create(['sent_at' => now()->subDay()]);
    $skipped = GuestEmailSend::factory()->forReservation($reservation)->skipped()->create();
    $otherBooking = GuestEmailSend::factory()->forReservation(Reservation::factory()->create(['property_id' => $property->id]))->create();

    $url = route('reservations.emails', ['property' => $property->code, 'reservation' => $reservation->id]);

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('hasGuestEmails', true)
        ->has('guestEmails', 2)
        ->where('guestEmails.0.id', $skipped->id)
        ->where('guestEmails.0.status.value', 'skipped')
        ->where('guestEmails.0.reason', 'Address refused')
        ->where('guestEmails.1.id', $delivered->id)
        ->where('guestEmails.1.status.value', 'delivered')
        ->missing('guestEmailCopy'));

    $this->get($url.'?copy='.$delivered->id)->assertInertia(fn (Assert $page) => $page->reloadOnly('guestEmailCopy', fn (Assert $reloaded) => $reloaded
        ->where('guestEmailCopy.id', $delivered->id)
        ->where('guestEmailCopy.html', $delivered->body_html)));
    $this->get($url.'?copy='.$otherBooking->id)->assertInertia(fn (Assert $page) => $page->reloadOnly('guestEmailCopy', fn (Assert $reloaded) => $reloaded
        ->where('guestEmailCopy', null)));
});

it('hides the Emails tab while the reservation has no email', function () {
    [$user, $property] = reportSetup();
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);

    $this->actingAs($user)->get(route('reservations.show', ['property' => $property->code, 'reservation' => $reservation->id]))
        ->assertInertia(fn (Assert $page) => $page->where('hasGuestEmails', false));
});

it('lists the property emails in Log › Sent emails with search and filters', function () {
    [$user, $property] = reportSetup();
    $ali = GuestEmailSend::factory()->to('ali@gmail.com')->create(['property_id' => $property->id, 'email' => GuestEmail::ThankYou]);
    $tan = GuestEmailSend::factory()->to('tan@yahoo.com')->skipped()->create(['property_id' => $property->id, 'subject' => 'Your booking at Sand Bay']);
    GuestEmailSend::factory()->to('ali@gmail.com')->create();
    $url = route('reports.sent-emails', $property);

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->component('reports/sent-emails')
        ->has('emails.data', 2));
    $this->get($url.'?filter[search]=ALI@gmail.com')->assertInertia(fn (Assert $page) => $page->has('emails.data', 1)->where('emails.data.0.id', $ali->id));
    $this->get($url.'?filter[search]=booking at')->assertInertia(fn (Assert $page) => $page->has('emails.data', 1)->where('emails.data.0.id', $tan->id));
    $this->get($url.'?filter[status]=skipped')->assertInertia(fn (Assert $page) => $page->has('emails.data', 1)->where('emails.data.0.id', $tan->id));
    $this->get($url.'?filter[email]=thank_you')->assertInertia(fn (Assert $page) => $page->has('emails.data', 1)->where('emails.data.0.id', $ali->id));
    $this->get($url.'?filter[status]=opened')->assertSessionHasErrors('filter.status');
});

it('opens Log › Sent emails only with reports and reservations access, and never another property\'s copy', function () {
    [$manager, $property] = reportSetup();
    $reportsOnly = User::factory()->for($property)->withPermissions([PermissionEnum::ReportsView])->create();
    $foreign = GuestEmailSend::factory()->create();
    $url = route('reports.sent-emails', $property);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($reportsOnly)->get($url)->assertForbidden();
    expect(collect(app(ActivityLogNavigation::class)->groups($property, $reportsOnly)[0]->items)->pluck('title')->all())->toBe(['Changelogs'])
        ->and(collect(app(ActivityLogNavigation::class)->groups($property, $manager)[0]->items)->pluck('title')->all())->toBe(['Changelogs', 'Sent emails']);

    $this->actingAs($manager)->get($url.'?copy='.$foreign->id)->assertInertia(fn (Assert $page) => $page->reloadOnly('copy', fn (Assert $reloaded) => $reloaded
        ->where('copy', null)));
});

it('deletes the guest\'s copies, by address and by their bookings, when the guest is archived', function () {
    [$owner, $property] = reportSetup(DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create(['email' => 'ali@gmail.com']);
    GuestEmailSend::factory()->to('Ali@gmail.com')->create(['property_id' => $property->id]);
    $booking = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id]);
    GuestEmailSend::factory()->forReservation($booking)->to('ali.old@yahoo.com')->create();
    $kept = GuestEmailSend::factory()->to('tan@yahoo.com')->create(['property_id' => $property->id]);
    $otherProperty = GuestEmailSend::factory()->to('ali@gmail.com')->create(['property_id' => Property::factory()->create()->id]);

    expect(app(AnonymizeGuest::class)($owner, $guest))->toBeTrue()
        ->and(GuestEmailSend::query()->pluck('id')->sort()->values()->all())->toBe(collect([$kept->id, $otherProperty->id])->sort()->values()->all());
});

it('refuses to edit a guest email that keeps its fixed text', function () {
    [$owner, $property] = reportSetup(DefaultRoleEnum::Owner);

    $this->actingAs($owner)
        ->put(route('settings.emails.update', ['property' => $property->code, 'email' => GuestEmail::BookingCancelled->value]), ['subject' => 'Hi', 'body' => 'Sorry'])
        ->assertNotFound();
});
