<?php

namespace App\Enums;

/**
 * The feed that fills a market calendar. A calendar without one is kept by hand.
 */
enum HolidaySource: string
{
    case MalaysiaPublicHolidays = 'malaysia_public_holidays';
    case MalaysiaSchoolHolidays = 'malaysia_school_holidays';

    public function label(): string
    {
        return match ($this) {
            self::MalaysiaPublicHolidays => __('Malaysia public holidays'),
            self::MalaysiaSchoolHolidays => __('Malaysia school holidays'),
        };
    }

    /**
     * The path of the feed on the Malaysia Holiday API.
     */
    public function path(): string
    {
        return match ($this) {
            self::MalaysiaPublicHolidays => 'holidays',
            self::MalaysiaSchoolHolidays => 'school-holidays',
        };
    }
}
