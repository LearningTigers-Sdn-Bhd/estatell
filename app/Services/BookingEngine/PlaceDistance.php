<?php

namespace App\Services\BookingEngine;

use App\Enums\PlaceDistanceKind;
use App\Models\NearbyPlace;

/**
 * How far a nearby place is from the property: a short walk in minutes, else the road distance, else a straight line
 * until Geoapify has measured it. See docs/29-booking-engine/06-content-registries.md#road-distance.
 */
readonly class PlaceDistance
{
    /** A longer walk is not offered, because we cannot tell whether it is pleasant, lit or has a pavement. */
    public const int SHORT_WALK_MINUTES = 20;

    /**
     * @param  float  $km  By road when known, else in a straight line.
     */
    private function __construct(public PlaceDistanceKind $kind, public float $km, private bool $hasRoad, private ?int $walkMinutes) {}

    /**
     * Null when the property has no location. The place needs the `distance_km` attribute from `NearbyPlaceSuggestions`.
     */
    public static function of(NearbyPlace $place): ?self
    {
        $straightLine = $place->getAttribute('distance_km');

        if ($straightLine === null) {
            return null;
        }

        $road = $place->pivot?->road_distance_km;
        $walkMinutes = $place->pivot?->walk_minutes;

        return new self(
            match (true) {
                $walkMinutes !== null && $walkMinutes <= self::SHORT_WALK_MINUTES => PlaceDistanceKind::Walk,
                $road !== null => PlaceDistanceKind::Road,
                default => PlaceDistanceKind::StraightLine,
            },
            (float) ($road ?? $straightLine),
            $road !== null,
            $walkMinutes,
        );
    }

    /**
     * One figure for guests: "About 9 min walk", "About 5.8 km by road" or "2.5 km in a straight line".
     */
    public function label(): string
    {
        return match ($this->kind) {
            PlaceDistanceKind::Walk => __('About :minutes min walk', ['minutes' => $this->walkMinutes]),
            PlaceDistanceKind::Road => __('About :km km by road', ['km' => self::km($this->km)]),
            PlaceDistanceKind::StraightLine => self::straightLine($this->km),
        };
    }

    /**
     * For staff, who check the figures: a short walk also shows the road distance.
     */
    public function staffLabel(): string
    {
        return $this->kind === PlaceDistanceKind::Walk && $this->hasRoad
            ? __('About :minutes min walk, :km km by road', ['minutes' => $this->walkMinutes, 'km' => self::km($this->km)])
            : $this->label();
    }

    public static function straightLine(float $km): string
    {
        return __(':km km in a straight line', ['km' => self::km($km)]);
    }

    /**
     * A place next door reads 0.1, never 0.0.
     */
    private static function km(float $km): string
    {
        return number_format(max($km, 0.1), 1);
    }
}
