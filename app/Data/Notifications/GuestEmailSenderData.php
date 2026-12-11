<?php

namespace App\Data\Notifications;

use Spatie\LaravelData\Data;

/**
 * Who a property's guest emails come from and where replies go, with the defaults filled in.
 * See docs/38-guest-emails/06-sending.md#from-address.
 */
class GuestEmailSenderData extends Data
{
    public function __construct(
        public string $name,
        /** `{slug}@guests.estatell.com`, or `GUEST_MAIL_FROM_ADDRESS` when the property has no slug. */
        public string $address,
        public ?string $replyTo,
    ) {}
}
