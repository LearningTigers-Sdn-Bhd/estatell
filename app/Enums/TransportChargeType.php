<?php

namespace App\Enums;

/**
 * How a leg is charged, for both modes: per person (scheduled boat, shared van), private (charter, private vehicle),
 * included in the package (road) or own boat (no charge). The label comes from the mode. Replaced `BoatMode` and
 * `TransferMode` in step 11. See docs/24-transportation/07-transportation.md#enums.
 */
enum TransportChargeType: string
{
    case PerPerson = 'per_person';
    case Private = 'private';
    case Included = 'included';
    case Own = 'own';

    public function label(TransportMode $mode): string
    {
        return match ([$mode, $this]) {
            [TransportMode::Boat, self::PerPerson] => __('Scheduled boat'),
            [TransportMode::Boat, self::Private] => __('Charter'),
            [TransportMode::Boat, self::Own] => __('Own boat'),
            [TransportMode::Road, self::PerPerson] => __('Shared'),
            [TransportMode::Road, self::Private] => __('Private vehicle'),
            default => __('In package'),
        };
    }

    /**
     * The charge types of one mode, in the order the pickers list them.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(TransportMode $mode): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label($mode)],
            $mode->strategy()->chargeTypes(),
        );
    }

    /**
     * The charge type an activity log entry from before step 11 stored as `mode` (scheduled, charter, shared).
     */
    public static function fromStored(string $value): ?self
    {
        return match ($value) {
            'scheduled', 'shared' => self::PerPerson,
            'charter' => self::Private,
            default => self::tryFrom($value),
        };
    }
}
