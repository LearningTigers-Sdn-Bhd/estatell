<?php

namespace App\Enums;

enum CostRecurrence: string
{
    case Once = 'once';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Once => __('Once'),
            self::Monthly => __('Monthly'),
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
