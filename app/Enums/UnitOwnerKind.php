<?php

namespace App\Enums;

/**
 * Whether a unit owner is a person or a company. A company also has a person in charge.
 * See docs/36-unit-owners/02-data-model.md.
 */
enum UnitOwnerKind: string
{
    case Individual = 'individual';
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::Individual => __('Individual'),
            self::Company => __('Company'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()],
            self::cases(),
        );
    }
}
