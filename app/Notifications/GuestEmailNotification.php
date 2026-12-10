<?php

namespace App\Notifications;

use App\Concerns\SendsGuestMail;
use App\Models\GuestEmailSend;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * An email to a guest about a booking. `SendGuestEmail` sends it and keeps a copy in Sent emails, then sets
 * `$guestEmailSendId` so the mail carries the copy's id and its mail log row can be linked.
 * See docs/38-guest-emails/04-sent-emails.md#sending.
 */
abstract class GuestEmailNotification extends Notification
{
    use SendsGuestMail {
        guestMailMessage as baseGuestMailMessage;
    }

    public ?int $guestEmailSendId = null;

    abstract public function toMail(object $notifiable): MailMessage;

    /**
     * The email as Sent emails keeps it. One with a secret (a door PIN) returns a copy with the secret masked.
     */
    public function forCopy(): static
    {
        return $this;
    }

    protected function guestMailMessage(): MailMessage
    {
        $message = $this->baseGuestMailMessage();

        if ($this->guestEmailSendId !== null) {
            $id = (string) $this->guestEmailSendId;
            $message->withSymfonyMessage(fn (Email $email) => $email->getHeaders()->addTextHeader(GuestEmailSend::HEADER, $id));
        }

        return $message;
    }
}
