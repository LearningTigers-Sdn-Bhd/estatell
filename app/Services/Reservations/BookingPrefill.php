<?php

namespace App\Services\Reservations;

use App\Enums\SellUnit;
use App\Models\Bed;
use App\Models\Property;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/**
 * What the New booking form starts with when it opens from the Timeline: `arrival`, `departure`, `rooms[]` and `beds[]`
 * in the query. Each part is checked alone. A bad or foreign value is ignored and that part stays blank; the other
 * parts still apply. A departure needs a good arrival, must be after it and within the longest stay. Each room becomes
 * one booking line; the beds become one line per room type, with those beds. A room that sells beds is not taken as a
 * room. At most {@see self::MAX_LINES} lines. See docs/18-front-desk/07-timeline-editing.md.
 */
class BookingPrefill
{
    /**
     * The longest wait for an arrival the booking form offers, in days.
     */
    private const WINDOW_DAYS = 1095;

    /**
     * The longest stay the booking form's departure menu offers, in nights.
     */
    private const LONGEST_STAY_NIGHTS = 365;

    /**
     * The most lines a booking takes (`StoreBookingRequest`), and the most beds a line takes.
     */
    private const MAX_LINES = 20;

    private const MAX_BEDS = 99;

    /**
     * @param  array<string, mixed>  $query
     * @return array{arrival: string|null, departure: string|null, lines: list<array{roomTypeId: int, roomId: int|null, bedIds: list<int>}>}
     */
    public function fromQuery(Property $property, array $query, CarbonImmutable $businessDate): array
    {
        $arrival = $this->arrival($query['arrival'] ?? null, $businessDate);

        return [
            'arrival' => $arrival,
            'departure' => $arrival === null ? null : $this->departure($query['departure'] ?? null, $arrival, $businessDate),
            'lines' => array_slice([
                ...$this->roomLines($property, $this->ids($query['rooms'] ?? null, self::MAX_LINES)),
                ...$this->bedLines($property, $this->ids($query['beds'] ?? null, self::MAX_BEDS)),
            ], 0, self::MAX_LINES),
        ];
    }

    private function arrival(mixed $value, CarbonImmutable $businessDate): ?string
    {
        if (! is_string($value) || Validator::make(['arrival' => $value], ['arrival' => ['date_format:Y-m-d']])->fails()) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $businessDate->getTimezone());

        return $date->lt($businessDate->startOfDay()) || $date->gt($businessDate->startOfDay()->addDays(self::WINDOW_DAYS)) ? null : $value;
    }

    private function departure(mixed $value, string $arrival, CarbonImmutable $businessDate): ?string
    {
        if (! is_string($value) || Validator::make(['departure' => $value], ['departure' => ['date_format:Y-m-d']])->fails()) {
            return null;
        }

        $arrivalDate = CarbonImmutable::createFromFormat('!Y-m-d', $arrival, $businessDate->getTimezone());
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $businessDate->getTimezone());

        return $date->lte($arrivalDate) || $date->gt($arrivalDate->addDays(self::LONGEST_STAY_NIGHTS)) ? null : $value;
    }

    /**
     * The whole-number ids of a query list, in order, without repeats and at most `$limit`. Anything else is skipped.
     *
     * @return list<int>
     */
    private function ids(mixed $value, int $limit): array
    {
        if (! is_array($value)) {
            return [];
        }

        $ids = array_map(intval(...), array_filter($value, fn (mixed $id): bool => is_string($id) && ctype_digit($id)));

        return array_slice(array_values(array_unique($ids)), 0, $limit);
    }

    /**
     * One line for each room that sells whole rooms, in the order asked.
     *
     * @param  list<int>  $ids
     * @return list<array{roomTypeId: int, roomId: int|null, bedIds: list<int>}>
     */
    private function roomLines(Property $property, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rooms = Room::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereHas('roomType', fn ($query) => $query->active()->where('sell_unit', SellUnit::Room))
            ->whereIn('id', $ids)
            ->get(['id', 'room_type_id'])
            ->keyBy('id');

        $lines = [];

        foreach ($ids as $id) {
            $room = $rooms->get($id);

            if ($room instanceof Room) {
                $lines[] = ['roomTypeId' => $room->room_type_id, 'roomId' => $room->id, 'bedIds' => []];
            }
        }

        return $lines;
    }

    /**
     * One line for each room type of the beds asked, with its beds in the order asked.
     *
     * @param  list<int>  $ids
     * @return list<array{roomTypeId: int, roomId: int|null, bedIds: list<int>}>
     */
    private function bedLines(Property $property, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $beds = Bed::query()
            ->active()
            ->whereHas('room', fn ($query) => $query
                ->where('property_id', $property->id)
                ->active()
                ->whereHas('roomType', fn ($types) => $types->active()->where('sell_unit', SellUnit::Bed)))
            ->whereIn('id', $ids)
            ->with('room:id,room_type_id')
            ->get(['id', 'room_id'])
            ->keyBy('id');

        $lines = [];

        foreach ($ids as $id) {
            $bed = $beds->get($id);

            if ($bed instanceof Bed) {
                $lines[$bed->room->room_type_id] ??= ['roomTypeId' => $bed->room->room_type_id, 'roomId' => null, 'bedIds' => []];
                $lines[$bed->room->room_type_id]['bedIds'][] = $bed->id;
            }
        }

        return array_values($lines);
    }
}
