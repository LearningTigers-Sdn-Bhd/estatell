<?php

namespace App\Services\Channels;

use App\Data\Reservations\NewUnitData;
use App\Enums\UnitStatus;
use App\Models\ReservationUnit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Matches the rooms of a Modified revision to the live units of its reservation. The channel manager gives a room no
 * id that stays the same between revisions, so a room is found by what it is: room type and rate plan, then dates,
 * then price. Order only decides between units that fit equally well. See docs/21-channels/05-booking-ingestion.md#matching-rooms.
 */
class ChannelRoomMatcher
{
    /** Same room type, rate plan, dates and price. */
    private const int EXACT = 0;

    /** Same room type, rate plan and dates. */
    private const int SAME_DATES = 1;

    /** Same room type and rate plan. */
    private const int SAME_PLAN = 2;

    /**
     * @param  Collection<int, ReservationUnit>  $units  The live units in order, with their nights.
     * @param  list<NewUnitData>  $lines
     * @param  array<int, array<string, mixed>>  $rooms  The rooms of the revision, in the order of `$lines`.
     */
    public function match(Collection $units, array $lines, array $rooms): ChannelRoomMatch
    {
        $free = $units->values()->all();
        $hasSurplus = count($free) > count($lines);
        $kept = [];
        $keptFits = [];

        foreach ([self::EXACT, self::SAME_DATES, self::SAME_PLAN] as $level) {
            foreach ($lines as $index => $line) {
                if (isset($kept[$index])) {
                    continue;
                }

                $candidates = array_filter($free, fn (ReservationUnit $unit): bool => $this->fit($unit, $line, $rooms[$index] ?? []) === $level);

                if ($candidates === []) {
                    continue;
                }

                $position = $this->pick($candidates, $index, $hasSurplus);
                $kept[$index] = $free[$position];
                $keptFits[$index] = $level;
                unset($free[$position]);
            }
        }

        $removed = array_values($free);
        $guessed = array_filter($removed, fn (ReservationUnit $unit): bool => array_any(
            $keptFits,
            fn (int $level, int $index): bool => $this->fit($unit, $lines[$index], $rooms[$index] ?? []) === $level,
        ));

        return new ChannelRoomMatch($kept, $removed, array_values($guessed));
    }

    /**
     * The position of the unit to keep among units that fit equally well. When a unit has to go, a checked-in one
     * stays. Otherwise the unit in the room's own place is kept.
     *
     * @param  non-empty-array<int, ReservationUnit>  $candidates
     */
    private function pick(array $candidates, int $index, bool $hasSurplus): int
    {
        if ($hasSurplus) {
            return array_find_key($candidates, fn (ReservationUnit $unit): bool => $unit->status === UnitStatus::CheckedIn) ?? array_key_first($candidates);
        }

        return isset($candidates[$index]) ? $index : array_key_first($candidates);
    }

    /**
     * How well the unit fits the room, or null when the room type or rate plan differs.
     *
     * @param  array<string, mixed>  $room
     */
    private function fit(ReservationUnit $unit, NewUnitData $line, array $room): ?int
    {
        if ($unit->room_type_id !== $line->roomTypeId || $unit->rate_plan_id !== $line->ratePlanId) {
            return null;
        }

        if (! $unit->arrival_date->equalTo($line->arrivalDate) || ! $unit->departure_date->equalTo($line->departureDate)) {
            return self::SAME_PLAN;
        }

        return $this->hasPrice($unit, $line, $room) ? self::EXACT : self::SAME_DATES;
    }

    /**
     * Whether the unit's nights add up to the room's amount, or to its day amounts: a new booking spreads the first
     * over the nights, and a modified one takes the second.
     *
     * @param  array<string, mixed>  $room
     */
    private function hasPrice(ReservationUnit $unit, NewUnitData $line, array $room): bool
    {
        $total = $this->sum($unit->nights->pluck('amount')->all());
        $days = is_array($room['days'] ?? null) ? array_filter($room['days'], is_numeric(...)) : [];

        return ($line->overrideTotal !== null && $total->isEqualTo($line->overrideTotal))
            || ($days !== [] && $total->isEqualTo($this->sum($days)));
    }

    /**
     * @param  array<mixed>  $amounts
     */
    private function sum(array $amounts): BigDecimal
    {
        return array_reduce($amounts, fn (BigDecimal $sum, mixed $amount): BigDecimal => $sum->plus((string) $amount), BigDecimal::zero());
    }
}
