<?php

namespace App\Services\Reservations;

use App\Data\Reservations\MarketSegmentData;
use App\Enums\ReservationStatus;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\Reservation;

/**
 * The market segments of a property. See docs/12-reservations/15-market-segments.md.
 */
class MarketSegments
{
    /**
     * Every segment for Settings, the active ones first, then by name, with its open bookings.
     *
     * @return list<MarketSegmentData>
     */
    public function all(Property $property): array
    {
        $open = Reservation::query()
            ->where('property_id', $property->id)
            ->whereNotNull('market_segment_id')
            ->whereIn('status', ReservationStatus::openCases())
            ->selectRaw('market_segment_id, count(*) as reservations')
            ->groupBy('market_segment_id')
            ->pluck('reservations', 'market_segment_id');

        return array_values($property->marketSegments()
            ->orderByDesc('active')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (MarketSegment $segment): MarketSegmentData => MarketSegmentData::fromModel($segment, (int) ($open[$segment->id] ?? 0)))
            ->all());
    }

    /**
     * True when a Confirmed or In house booking has the segment. Such a booking blocks Delete.
     */
    public function isUsedByOpenBooking(MarketSegment $segment): bool
    {
        return Reservation::query()
            ->where('market_segment_id', $segment->id)
            ->whereIn('status', ReservationStatus::openCases())
            ->exists();
    }

    /**
     * The picker list: the active segments by name, in one query. Empty when the property has none, so the booking
     * form hides the field.
     *
     * @return list<MarketSegmentData>
     */
    public function options(Property $property): array
    {
        return array_values($property->marketSegments()
            ->active()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (MarketSegment $segment): MarketSegmentData => MarketSegmentData::fromModel($segment))
            ->all());
    }

    public function isAvailable(Property|int $property, int $segmentId): bool
    {
        return MarketSegment::query()
            ->where('property_id', $property instanceof Property ? $property->id : $property)
            ->active()
            ->whereKey($segmentId)
            ->exists();
    }

    /**
     * True when another segment of the property has the name, ignoring case.
     */
    public function nameTaken(int $propertyId, string $name, ?int $exceptId = null): bool
    {
        return MarketSegment::query()
            ->where('property_id', $propertyId)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }
}
