<?php

namespace App\Actions\Notifications;

use App\Enums\NotificationType;
use App\Models\Property;
use App\Notifications\ConnectionProblemNotification;
use App\Services\Staff\PropertyStaff;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class NotifyConnectionProblem
{
    /** The longest body, so a long provider error stays readable in the list. */
    private const int BODY_LIMIT = 300;

    public function __construct(private PropertyStaff $propertyStaff) {}

    /**
     * Tell the active staff of the property who hold the type's permission that an outside system failed. The caller
     * decides when to send, once per failure. The notification applies the property and user preferences and is sent
     * after the caller's transaction commits. See docs/04-notifications/05-in-app-notifications.md.
     */
    public function __invoke(Property $property, NotificationType $type, string $title, string $body, string $url): void
    {
        $message = new ConnectionProblemNotification($type, $property->code, $title, Str::limit(trim($body), self::BODY_LIMIT), $url);

        Notification::send($this->propertyStaff->withPermission($property->id, (string) $type->recipientPermission()), $message);
    }
}
