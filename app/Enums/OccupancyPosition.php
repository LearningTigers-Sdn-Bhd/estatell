<?php

namespace App\Enums;

/**
 * Where the Timeline's occupancy rows stay while the rooms scroll. See docs/18-front-desk/03-stay-view.md#occupancy-rows.
 */
enum OccupancyPosition: string
{
    case Top = 'top';
    case Bottom = 'bottom';

    public function label(): string
    {
        return match ($this) {
            self::Top => __('Top'),
            self::Bottom => __('Bottom'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $position): array => ['value' => $position->value, 'label' => $position->label()],
            self::cases(),
        );
    }
}
