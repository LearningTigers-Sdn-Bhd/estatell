<?php

namespace App\Enums;

enum CostScope: string
{
    case AllUnits = 'all_units';
    case ChosenUnits = 'chosen_units';

    public function label(): string
    {
        return match ($this) {
            self::AllUnits => __('All units'),
            self::ChosenUnits => __('Chosen units'),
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
