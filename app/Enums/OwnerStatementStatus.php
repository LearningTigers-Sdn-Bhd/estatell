<?php

namespace App\Enums;

enum OwnerStatementStatus: string
{
    case Issued = 'issued';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Issued => __('Issued'),
            self::Superseded => __('Superseded'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Issued => Tone::Success,
            self::Superseded => Tone::Neutral,
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return $this === self::Issued && $status === self::Superseded;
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
