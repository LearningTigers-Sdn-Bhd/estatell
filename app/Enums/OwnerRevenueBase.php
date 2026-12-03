<?php

namespace App\Enums;

enum OwnerRevenueBase: string
{
    case BeforeOta = 'before_ota';
    case AfterOta = 'after_ota';

    public function label(): string
    {
        return match ($this) {
            self::BeforeOta => __('Before OTA commission'),
            self::AfterOta => __('After OTA commission'),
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
