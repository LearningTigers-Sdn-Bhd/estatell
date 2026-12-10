<?php

namespace App\Concerns;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Every email to a guest starts here, so it goes through the guest mailer (the Estatell Guests team in production)
 * and from the guest address, never through the team that sends staff and system mail.
 * See docs/38-guest-emails/08-deliverability.md#guest-mailer.
 */
trait SendsGuestMail
{
    protected function guestMailMessage(): MailMessage
    {
        return (new MailMessage)
            ->mailer((string) config('mail.guest_mailer'))
            ->from((string) config('mail.guest_from.address'), (string) config('mail.from.name'));
    }
}
