<?php

namespace App\Enums;

use App\Models\TransportDeparture;

/**
 * Which way a leg goes: in to the property on the unit's arrival date, or out on its departure date. Boats and land
 * transfers share it; the label names the mode. See docs/24-transportation/02-data-model.md#enums.
 */
enum TransportDirection: string
{
    case In = 'in';
    case Out = 'out';

    public function label(TransportMode $mode): string
    {
        return match ([$mode, $this]) {
            [TransportMode::Boat, self::In] => __('Boat in'),
            [TransportMode::Boat, self::Out] => __('Boat out'),
            [TransportMode::Road, self::In] => __('Transfer in'),
            [TransportMode::Road, self::Out] => __('Transfer out'),
        };
    }

    /**
     * The label of one leg, or of a later part of a transfer in parts: "Boat in", "Transfer in" or "Transfer in, part 2".
     * Part 1 keeps the plain words, as a transfer had before it had parts. Only a road transfer has parts.
     * See docs/24-transportation/11-multi-leg-transfers.md.
     */
    public function legLabel(TransportMode $mode, int $part = 1): string
    {
        $label = $this->label($mode);

        return $part === 1 ? $label : __(':direction, part :part', ['direction' => $label, 'part' => $part]);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(TransportMode $mode): array
    {
        return array_map(
            fn (self $direction): array => ['value' => $direction->value, 'label' => $direction->label($mode)],
            self::cases(),
        );
    }

    /**
     * The time at the property: the arrival for Boat in, the departure for Boat out. Returns `HH:MM:SS`.
     */
    public function propertyTime(TransportDeparture $departure): string
    {
        return match ($this) {
            self::In => $departure->arrives_at,
            self::Out => $departure->leaves_at,
        };
    }

    /**
     * The unit statuses that can change a leg in this direction: In only before check-in; Out until check-out.
     *
     * @return list<UnitStatus>
     */
    public function unitStatuses(): array
    {
        return match ($this) {
            self::In => [UnitStatus::Confirmed],
            self::Out => [UnitStatus::Confirmed, UnitStatus::CheckedIn],
        };
    }

    /** The stay date a leg in this direction sits on: the arrival for In, the departure for Out. */
    public function tripDateColumn(): string
    {
        return match ($this) {
            self::In => 'arrival_date',
            self::Out => 'departure_date',
        };
    }

    /** The unit's expected time a boat leg in this direction sets: the arrival time for In, the departure time for Out. */
    public function unitTimeColumn(): string
    {
        return match ($this) {
            self::In => 'arrival_time',
            self::Out => 'departure_time',
        };
    }
}
