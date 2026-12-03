<?php

namespace App\Enums;

/**
 * Which occupancy rows the Timeline shows when the property sells both private rooms and shared dorms. Total counts
 * every room and bed as one unit. See docs/18-front-desk/03-stay-view.md#occupancy-rows.
 */
enum TimelineOccupancyRows: string
{
    case Total = 'total';
    case Split = 'split';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Total => __('Total'),
            self::Split => __('Split'),
            self::Both => __('Both'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $rows): array => ['value' => $rows->value, 'label' => $rows->label()],
            self::cases(),
        );
    }
}
