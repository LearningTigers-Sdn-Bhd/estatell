<?php

namespace App\Enums;

use App\Services\Transportation\BoatTransport;
use App\Services\Transportation\RoadTransport;
use App\Services\Transportation\TransportStrategy;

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

    /** The mode's badge tone: boats info, road neutral. The label always says the mode. */
    public function tone(): Tone
    {
        return match ($this) {
            self::Boat => Tone::Info,
            self::Road => Tone::Neutral,
        };
    }

    /** The class that holds what differs by mode (Decision 9). */
    public function strategy(): TransportStrategy
    {
        return match ($this) {
            self::Boat => app(BoatTransport::class),
            self::Road => app(RoadTransport::class),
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

    /** The route's per person price, as its picker names it. */
    public function perPersonPriceLabel(): string
    {
        return match ($this) {
            self::Boat => __('Scheduled boat'),
            self::Road => __('Shared'),
        };
    }

    /** The route's once per trip price, as its picker names it. */
    public function privatePriceLabel(): string
    {
        return match ($this) {
            self::Boat => __('Charter'),
            self::Road => __('Private vehicle'),
        };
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
