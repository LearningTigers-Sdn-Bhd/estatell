<?php

use App\Concerns\SendsGuestMail;
use App\Enums\MailStatus;
use App\Models\MailEvent;
use App\Notifications\ConciergeStayLink;
use App\Notifications\ConciergeWalkInConfirmed;
use App\Notifications\EInvoiceForGuest;
use App\Notifications\LateOnlinePaymentRefunded;
use App\Notifications\NightAuditCompleted;
use App\Notifications\OnlineBookingCancelled;
use App\Notifications\OnlineBookingConfirmed;
use App\Notifications\PosDigitalReceipt;
use App\Notifications\StaffInvitationNotification;
use App\Notifications\StayCheckedOutThanks;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config([
        'mail.guest_mailer' => 'millionsend_guests',
        'mail.guest_from.address' => 'bookings@guests.estatell.test',
        'mail.mailers.millionsend_guests' => ['transport' => 'millionsend', 'api_key' => 'guest_key'],
        'services.millionsend.base_url' => 'https://mail.example.test',
        'services.millionsend.api_key' => 'app_key',
    ]);
});

it('sends every guest notification through the guest mailer', function (string $notification) {
    expect(class_uses_recursive($notification))->toContain(SendsGuestMail::class);
})->with([
    OnlineBookingConfirmed::class,
    OnlineBookingCancelled::class,
    ConciergeStayLink::class,
    ConciergeWalkInConfirmed::class,
    StayCheckedOutThanks::class,
    EInvoiceForGuest::class,
    PosDigitalReceipt::class,
    LateOnlinePaymentRefunded::class,
]);

it('keeps staff and system mail off the guest mailer', function (string $notification) {
    expect(class_uses($notification))->not->toContain(SendsGuestMail::class);
})->with([StaffInvitationNotification::class, NightAuditCompleted::class]);

it('sends guest mail with the guest team key and from the guest address', function () {
    Http::fake(['mail.example.test/*' => Http::response(['id' => 'prov-1'], 200)]);

    Notification::route('mail', 'guest@example.test')->notifyNow(new LateOnlinePaymentRefunded('Sand Bay', 'Ali', 'RM 100.00'));

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer guest_key')
        && str_contains($request['from'], '<bookings@guests.estatell.test>'));
    expect(MailEvent::query()->sole())->status->toBe(MailStatus::Sent)->provider_message_id->toBe('prov-1');
});

it('logs a refused send as failed without throwing, so the job does not retry', function () {
    Http::fake(['*' => Http::response(['statusCode' => 403, 'name' => 'sending_paused', 'message' => 'Sending is paused'], 403)]);

    Notification::route('mail', 'guest@example.test')->notifyNow(new LateOnlinePaymentRefunded('Sand Bay', 'Ali', 'RM 100.00'));

    expect(MailEvent::query()->sole())
        ->status->toBe(MailStatus::Failed)
        ->notification_type->toBe('LateOnlinePaymentRefunded')
        ->error->toContain('MillionSend 403');
});

it('never falls back to the app team key when the guest key is missing', function () {
    config(['mail.mailers.millionsend_guests.api_key' => null]);

    Mail::mailer('millionsend_guests');
})->throws(InvalidArgumentException::class, 'MILLIONSEND_GUESTS_API_KEY');
