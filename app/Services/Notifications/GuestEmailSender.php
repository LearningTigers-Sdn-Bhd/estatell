<?php

namespace App\Services\Notifications;

use App\Data\Notifications\GuestEmailSenderData;
use App\Models\Property;
use Illuminate\Support\Str;

/**
 * Who a property's guest emails come from and where replies go. The From address is `{slug}@` on the guest mail
 * domain, so one verified domain covers every property. See docs/38-guest-emails/06-sending.md#from-address.
 */
class GuestEmailSender
{
    public function for(Property $property): GuestEmailSenderData
    {
        $property->loadMissing('emailSetting');
        $setting = $property->emailSetting;
        $fallback = (string) config('mail.guest_from.address');

        return new GuestEmailSenderData(
            name: filled($setting?->sender_name) ? (string) $setting->sender_name : $property->name,
            address: filled($property->slug) ? $property->slug.'@'.Str::after($fallback, '@') : $fallback,
            replyTo: filled($setting?->reply_to) ? (string) $setting->reply_to : ($property->contact_email ?: null),
        );
    }
}
