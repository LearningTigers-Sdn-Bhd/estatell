<?php

namespace App\Actions\Notifications;

use App\Models\Property;
use App\Models\User;

/**
 * Save who the property's guest emails come from and where replies go. An empty field means the default. Logs
 * `email_settings.updated` with the old and new values when something changed. See docs/38-guest-emails/06-sending.md.
 */
class UpdateGuestEmailSender
{
    public function __invoke(User $actor, Property $property, ?string $senderName, ?string $replyTo): void
    {
        $setting = $property->emailSetting()->firstOrNew();
        $old = ['sender_name' => $setting->sender_name, 'reply_to' => $setting->reply_to];
        $setting->fill(['sender_name' => $senderName, 'reply_to' => $replyTo]);

        if ($setting->exists && ! $setting->isDirty()) {
            return;
        }

        $setting->save();
        $property->setRelation('emailSetting', $setting);

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('email_settings.updated')
            ->withProperties(['property_id' => $property->id, 'old' => $old, 'attributes' => ['sender_name' => $senderName, 'reply_to' => $replyTo]])
            ->log('Email settings updated');
    }
}
