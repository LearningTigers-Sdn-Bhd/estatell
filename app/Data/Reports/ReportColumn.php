<?php

namespace App\Data\Reports;

use App\Enums\ColumnAlign;
use App\Enums\TransportMode;
use Spatie\LaravelData\Data;

/**
 * One column of a report. The `key` is stable: stored layouts refer to it, so renaming a key is a migration. A column
 * with a `feature` (a Pennant feature class) is left out of the layout while the feature is off for the property, and one
 * with a `transportMode` while Transportation does not include that mode. A
 * `money` column shows plain amounts; its heading carries the property currency (`ADR (MYR)`). A column with
 * `joinsSavedLayouts` false stays hidden in a layout saved before the column existed, whatever its default. One with
 * `splitsSellUnits` is left out unless the property has both private room types and dorm room types. One with
 * `activityCrew` is left out unless the property has an activity that needs a guide or a boat.
 */
class ReportColumn extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public ColumnAlign $align,
        public bool $defaultVisible,
        public ?string $feature = null,
        public bool $money = false,
        public ?TransportMode $transportMode = null,
        public bool $joinsSavedLayouts = true,
        public bool $splitsSellUnits = false,
        public bool $activityCrew = false,
    ) {}
}
