<?php

namespace App\Concerns;

use App\Data\Notifications\GuestEmailSenderData;
use App\Services\Notifications\GuestEmailSender;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Every email to a guest starts here, so it goes through the guest mailer (the Estatell Guests team in production)
 * and from the guest address, never through the team that sends staff and system mail.
 * See docs/38-guest-emails/08-deliverability.md#guest-mailer.
 *
 * The sender sets `$sender` ({@see GuestEmailSender}) before it sends: the property's
 * sender name, its `{slug}@` address and its reply-to. Without it the mail comes from the plain guest address.
 * See docs/38-guest-emails/06-sending.md#from-address.
 */
trait SendsGuestMail
{
    public ?GuestEmailSenderData $sender = null;

    protected function guestMailMessage(): MailMessage
    {
        $message = (new MailMessage)->mailer((string) config('mail.guest_mailer'));

        if ($this->sender === null) {
            return $message->from((string) config('mail.guest_from.address'), (string) config('mail.from.name'));
        }

        $message->from($this->sender->address, $this->sender->name);

        if ($this->sender->replyTo !== null) {
            $message->replyTo($this->sender->replyTo, $this->sender->name);
        }

        return $message;
    }
}
