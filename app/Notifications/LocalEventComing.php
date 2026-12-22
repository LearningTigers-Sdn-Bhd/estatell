<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\MarketDate;
use App\Models\Property;

/**
 * Tells staff who manage rates, in the app only, that an event near the property is coming, so they can check their
 * prices. It opens the rate calendar on the event's dates. See docs/08-rates/05-market-calendar.md#reminders.
 */
class LocalEventComing extends PropertyNotification
{
    public function __construct(
        public string $propertyCode,
        public string $eventName,
        public ?string $city,
        public string $startsOn,
        public string $dates,
    ) {
        parent::__construct(NotificationType::LocalEventComing);
    }

    public static function forDate(Property $property, MarketDate $date): self
    {
        return new self(
            propertyCode: $property->code,
            eventName: $date->name,
            city: $date->city,
            startsOn: $date->starts_on->toDateString(),
            dates: $date->starts_on->equalTo($date->ends_on)
                ? $date->starts_on->format('j M Y')
                : $date->starts_on->format('j M Y').' – '.$date->ends_on->format('j M Y'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type->value,
            'title' => __('Upcoming event: :name', ['name' => $this->eventName]),
            'body' => __(':event. Demand may rise, so check your rates.', [
                'event' => implode(', ', array_filter([$this->eventName, $this->city, $this->dates])),
            ]),
            'property_code' => $this->propertyCode,
            'url' => route('rates.calendar', ['property' => $this->propertyCode, 'from' => $this->startsOn]),
        ];
    }
}
