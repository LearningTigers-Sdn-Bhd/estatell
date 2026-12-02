<?php

namespace App\Enums;

/**
 * How much the booking summary breaks down each unit's charges. Only the rows change: the taxes, the total and the
 * balance due are the same at every level. See docs/12-reservations/08-booking-summary.md#detail-level.
 */
enum DocumentDetailLevel: string
{
    case Summary = 'summary';
    case Standard = 'standard';
    case Detailed = 'detailed';

    public function label(): string
    {
        return match ($this) {
            self::Summary => __('Summary'),
            self::Standard => __('Standard'),
            self::Detailed => __('Detailed'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Summary => __('One row per room with its total.'),
            self::Standard => __('Equal nights merged, each other charge on its own row.'),
            self::Detailed => __('One row per night.'),
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => [
            'value' => $case->value,
            'label' => $case->label(),
            'description' => $case->description(),
        ], self::cases());
    }
}
