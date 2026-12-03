<?php

namespace App\Enums;

/**
 * The header of the registration card: one line, or the letterhead other documents print.
 * See docs/16-registration/01-card-fields.md#ui.
 */
enum RegistrationCardHeader: string
{
    case Compact = 'compact';
    case Normal = 'normal';

    public function label(): string
    {
        return match ($this) {
            self::Compact => __('Compact'),
            self::Normal => __('Normal'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Compact => __('A small logo and the property name on one line'),
            self::Normal => __('The same header as your other documents'),
        };
    }

    /** @return list<array{value: string, label: string, description: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label(), 'description' => $case->description()], self::cases());
    }
}
