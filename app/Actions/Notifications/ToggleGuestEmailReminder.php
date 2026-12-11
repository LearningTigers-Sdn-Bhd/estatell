<?php

namespace App\Actions\Notifications;

use App\Enums\GuestEmail;
use App\Models\Property;
use App\Models\User;
use InvalidArgumentException;

/**
 * Turns the Payment reminder or Pre-arrival information on or off for a property. Logs `guest_email.reminder_toggled`
 * when the switch changes. See docs/38-guest-emails/05-automatic-emails.md#reminders.
 */
class ToggleGuestEmailReminder
{
    public function __invoke(User $actor, Property $property, GuestEmail $email, bool $enabled): void
    {
        $column = match ($email) {
            GuestEmail::PaymentReminder => 'payment_reminder_enabled',
            GuestEmail::PreArrival => 'pre_arrival_enabled',
            default => throw new InvalidArgumentException("{$email->value} is not a reminder."),
        };

        $setting = $property->emailSetting()->firstOrNew();
        $was = (bool) ($setting->{$column} ?? true);

        if ($was === $enabled) {
            return;
        }

        $setting->forceFill([$column => $enabled])->save();
        $property->setRelation('emailSetting', $setting);

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('guest_email.reminder_toggled')
            ->withProperties(['property_id' => $property->id, 'email' => $email->value, 'old' => ['enabled' => $was], 'attributes' => ['enabled' => $enabled]])
            ->log(($enabled ? 'Turned on: ' : 'Turned off: ').$email->label());
    }
}
