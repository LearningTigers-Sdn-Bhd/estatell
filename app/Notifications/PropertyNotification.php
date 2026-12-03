<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Property;
use App\Models\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

abstract class PropertyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public NotificationType $type)
    {
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return [];
        }

        return $this->preferences()->channelsFor($notifiable, $this->type, $this->property());
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return in_array($channel, $this->via($notifiable), true);
    }

    /**
     * The property the news is about, so its notification settings apply and not those of the user's home property.
     */
    protected function property(): ?Property
    {
        $code = get_object_vars($this)['propertyCode'] ?? null;

        return is_string($code) ? Property::query()->with('notificationSettings')->where('code', $code)->first() : null;
    }

    private function preferences(): NotificationPreferences
    {
        return app(NotificationPreferences::class);
    }
}
