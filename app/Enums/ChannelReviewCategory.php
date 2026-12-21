<?php

namespace App\Enums;

/**
 * The score categories OTA reviews use, as the channel manager names them.
 */
enum ChannelReviewCategory: string
{
    case Clean = 'clean';
    case Comfort = 'comfort';
    case Facilities = 'facilities';
    case Location = 'location';
    case Staff = 'staff';
    case Value = 'value';
    case Accuracy = 'accuracy';
    case Checkin = 'checkin';
    case Communication = 'communication';

    public function label(): string
    {
        return match ($this) {
            self::Clean => __('Cleanliness'),
            self::Comfort => __('Comfort'),
            self::Facilities => __('Facilities'),
            self::Location => __('Location'),
            self::Staff => __('Staff'),
            self::Value => __('Value for money'),
            self::Accuracy => __('Accuracy'),
            self::Checkin => __('Check-in'),
            self::Communication => __('Communication'),
        };
    }

    /**
     * The label of a category code, or the code itself in words when it is not known.
     */
    public static function labelFor(string $code): string
    {
        return self::tryFrom($code)?->label() ?? ucfirst(str_replace('_', ' ', $code));
    }
}
