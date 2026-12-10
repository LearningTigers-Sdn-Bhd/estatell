<?php

namespace App\Services\Guests;

use App\Enums\MailStatus;
use App\Models\MailEvent;

/**
 * Checks a guest's email address before Estatell sends to it. Nothing here refuses an address on entry: staff can
 * always save one. Sending uses these checks to skip an address that would bounce. The misspelling hint lives in the
 * browser (resources/js/lib/email-suggestion.ts). See docs/38-guest-emails/08-deliverability.md#address-check.
 */
class GuestEmailAddress
{
    public function __construct(private MailDomainLookup $domains) {}

    /**
     * The address is well formed and its domain takes mail.
     */
    public function canReceiveMail(string $email): bool
    {
        $email = trim($email);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        return $this->domains->acceptsMail(substr($email, strrpos($email, '@') + 1));
    }

    /**
     * Mail to this address bounced or drew a complaint before, from any property. A dead address is dead for everyone.
     */
    public function bouncedBefore(string $email): bool
    {
        return MailEvent::query()
            ->whereBlind('recipient', MailEvent::RECIPIENT_INDEX, trim($email))
            ->whereIn('status', [MailStatus::Bounced, MailStatus::Complained])
            ->exists();
    }

    /**
     * Safe to send to: it can receive mail and never bounced or complained.
     */
    public function isSendable(string $email): bool
    {
        return $this->canReceiveMail($email) && ! $this->bouncedBefore($email);
    }
}
