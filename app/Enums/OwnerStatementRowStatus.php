<?php

namespace App\Enums;

enum OwnerStatementRowStatus: string
{
    case NotIssued = 'not_issued';
    case Issued = 'issued';
    case OutOfDate = 'out_of_date';
    case InProgress = 'in_progress';

    public function label(): string
    {
        return match ($this) {
            self::NotIssued => __('Not issued'),
            self::Issued => __('Issued'),
            self::OutOfDate => __('Out of date'),
            self::InProgress => __('In progress'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::NotIssued => Tone::Neutral,
            self::Issued => Tone::Success,
            self::OutOfDate => Tone::Warning,
            self::InProgress => Tone::Info,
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
