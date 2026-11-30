<?php

namespace App\Enums;

/**
 * How guests travel: by boat or by road. Every Transportation row belongs to one mode.
 * See docs/24-transportation/07-transportation.md.
 */
enum TransportMode: string
{
    case Boat = 'boat';
    case Road = 'road';

    public function label(): string
    {
        return match ($this) {
            self::Boat => __('Boat'),
            self::Road => __('Road'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
            self::cases(),
        );
    }

    /**
     * The mode's name as a tick under the Transportation feature on the admin Features tab.
     */
    public function featureLabel(): string
    {
        return match ($this) {
            self::Boat => __('Boats'),
            self::Road => __('Land transfers'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function featureOptions(): array
    {
        return array_map(
            fn (self $mode): array => ['value' => $mode->value, 'label' => $mode->featureLabel()],
            self::cases(),
        );
    }
}
