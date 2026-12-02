<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UnitOwnerLinkInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $unitOwnerUserId, public string $propertyName, public string $unitOwnerName)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** @param User $notifiable */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->markdown('notifications::email', [
                'mailTitle' => __(':property invited you', ['property' => $this->propertyName]),
                'propertyName' => $this->propertyName,
                'mailDetails' => [__('Property') => $this->propertyName, __('Unit owner') => $this->unitOwnerName],
            ])
            ->subject(__(':property invited you to its unit owner portal', ['property' => $this->propertyName]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__(':property set your email as the portal login of :unitOwner. Accept the invitation to view their units.', [
                'property' => $this->propertyName,
                'unitOwner' => $this->unitOwnerName,
            ]))
            ->action(__('Open the unit owner portal'), route('owner.index'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'unit_owner_link_invitation',
            'title' => __(':property invited you', ['property' => $this->propertyName]),
            'body' => __('Accept the portal login of :unitOwner.', ['unitOwner' => $this->unitOwnerName]),
            'unit_owner_user_id' => $this->unitOwnerUserId,
        ];
    }
}
