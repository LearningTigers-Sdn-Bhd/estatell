<?php

namespace App\Data\Notifications;

use App\Enums\NotificationFeature;
use Spatie\LaravelData\Data;

/**
 * One choice of the in-app feature filter: the feature and whether the user hides it.
 */
class NotificationFeatureOptionData extends Data
{
    public function __construct(
        public NotificationFeature $value,
        public string $label,
        public string $icon,
        public bool $hidden,
    ) {}

    /**
     * @param  list<NotificationFeature>  $hidden
     */
    public static function fromEnum(NotificationFeature $feature, array $hidden): self
    {
        return new self(
            value: $feature,
            label: $feature->label(),
            icon: $feature->icon(),
            hidden: in_array($feature, $hidden, true),
        );
    }
}
