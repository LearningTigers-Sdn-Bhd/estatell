<?php

namespace App\Enums;

/**
 * What a run carries: guests, a job with no guests, or an activity trip (the guests of an activity session, kind Activity,
 * road only). See docs/24-transportation/02-data-model.md#enums.
 */
enum RunKind: string
{
    case Guests = 'guests';
    case Job = 'job';
    case Activity = 'activity';

    public function label(): string
    {
        return match ($this) {
            self::Guests => __('Guest trip'),
            self::Job => __('Boat job'),
            self::Activity => __('Activity trip'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()],
            self::cases(),
        );
    }
}
