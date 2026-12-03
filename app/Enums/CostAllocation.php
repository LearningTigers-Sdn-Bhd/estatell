<?php

namespace App\Enums;

enum CostAllocation: string
{
    case Equally = 'equally';
    case ByNights = 'by_nights';

    public function label(): string
    {
        return match ($this) {
            self::Equally => __('Equally'),
            self::ByNights => __('By nights booked'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $option): array => ['value' => $option->value, 'label' => $option->label()],
            self::cases(),
        );
    }
}
