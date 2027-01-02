<?php

namespace App\Services\ExtraBeds;

use App\Models\Property;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Carbon\CarbonImmutable;

/**
 * The first night an extra bed can still be assigned or charged: the business date, or today before the property has
 * one. A plain date without the property's time zone, so it compares with the stored dates.
 */
class ExtraBedToday
{
    public function __construct(private CurrentBusinessDate $currentBusinessDate, private PropertyToday $propertyToday) {}

    public function date(Property $property): CarbonImmutable
    {
        return CarbonImmutable::parse(($this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property))->toDateString());
    }
}
