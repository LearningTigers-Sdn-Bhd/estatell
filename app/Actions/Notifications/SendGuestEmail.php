<?php

namespace App\Actions\Notifications;

use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendError;
use App\Enums\GuestEmailSendStatus;
use App\Models\GuestEmailSend;
use App\Models\Property;
use App\Models\Reservation;
use App\Notifications\GuestEmailNotification;
use App\Services\Guests\GuestEmailAddress;
use App\Services\Notifications\GuestEmailSender;
use App\Services\Notifications\MailActorResolver;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Send one email to a guest and keep its copy in Sent emails. Every guest email about a booking goes through here.
 * In order: set the property's sender, check the address, render the copy, write the `guest_email_sends` row, queue the mail on the guest mailer
 * and log `guest_email.sent` on the reservation. A refused address writes a `skipped` row and sends nothing. A send
 * that throws marks the row failed and throws on.
 * See docs/38-guest-emails/04-sent-emails.md#sending.
 */
class SendGuestEmail
{
    public function __construct(
        private GuestEmailAddress $addresses,
        private GuestEmailSender $senders,
        private MarkGuestEmailSendFailed $markFailed,
    ) {}

    public function __invoke(int $propertyId, ?Reservation $reservation, GuestEmail $email, string $to, GuestEmailNotification $notification): GuestEmailSend
    {
        $to = trim($to);
        $notification->sender = $this->senders->for(Property::query()->findOrFail($propertyId));
        $mail = $notification->forCopy()->toMail(new AnonymousNotifiable);
        $cc = array_values(array_map(fn (array $address): string => (string) $address[0], $mail->cc));
        $bcc = array_values(array_map(fn (array $address): string => (string) $address[0], $mail->bcc));
        $refused = ! $this->addresses->isSendable($to);

        $send = GuestEmailSend::query()->create([
            'property_id' => $propertyId,
            'reservation_id' => $reservation?->id,
            'email' => $email,
            'recipients' => json_encode(['to' => [$to], 'cc' => $cc, 'bcc' => $bcc]),
            'recipient' => $to,
            'recipient_count' => 1 + count($cc) + count($bcc),
            'from_address' => $notification->sender->address,
            'subject' => Str::limit((string) $mail->subject, 200, ''),
            'body_html' => (string) $mail->render(),
            'status' => $refused ? GuestEmailSendStatus::Skipped : GuestEmailSendStatus::Queued,
            'error' => $refused ? GuestEmailSendError::AddressRefused : null,
            'sent_at' => now(),
        ]);

        if ($refused) {
            return $send;
        }

        $notification->guestEmailSendId = $send->id;

        try {
            Context::scope(
                fn () => Notification::route('mail', $to)->notify($notification),
                hidden: [MailActorResolver::PROPERTY_CONTEXT_KEY => $propertyId],
            );
        } catch (Throwable $exception) {
            // A mail sent at once threw. A queued one is marked by GuestEmailNotification::failed() instead.
            ($this->markFailed)($send->id);

            throw $exception;
        }

        if ($reservation !== null) {
            activity()
                ->performedOn($reservation)
                ->event('guest_email.sent')
                ->withProperties(['property_id' => $propertyId, 'guest_email_send_id' => $send->id, 'email' => $email->value])
                ->log('Emailed the guest: '.$email->label());
        }

        return $send;
    }
}
