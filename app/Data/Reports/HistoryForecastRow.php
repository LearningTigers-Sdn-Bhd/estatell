<?php

namespace App\Data\Reports;

use App\Data\Shared\BadgeData;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One row of History & forecast: one date. The property names are the column keys of `ReportKey::HistoryForecast`.
 * `key` is the date. `available`, `sold` and `complimentary` count rooms and beds as one unit each. `receipts` is null
 * and `no_shows` are null for a forecast date, which has none yet. `extra_charges` is `food_revenue` + `other_revenue`.
 * `house_use` and `out_of_order` are the rooms and beds a block keeps off sale, so they are not in `available`.
 * `dorm_available` and `dorm_sold` are the beds in `available` and `sold`, for the totals; they are not columns. The
 * private or dorm occupancy is null when the date has none on sale. See docs/22-reports/04-history-and-forecast.md.
 */
class HistoryForecastRow extends Data implements ReportRow
{
    public function __construct(
        public string $key,
        public string $date,
        public BadgeData $basis,
        public int $available,
        public int $sold,
        public int $complimentary,
        public string $occupancy,
        public string $adr,
        public string $revpar,
        public int $pax,
        public string $room_charges,
        public string $extra_charges,
        public string $tax,
        public ?string $receipts,
        public int $arrivals,
        public int $departures,
        public int $day_use,
        public ?int $no_shows,
        public int $house_use,
        public int $out_of_order,
        public string $food_revenue,
        public string $other_revenue,
        public ?string $private_occupancy,
        public ?string $dorm_occupancy,
        public int $dorm_available,
        public int $dorm_sold,
    ) {}

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'date' => CarbonImmutable::parse($this->date)->format('D j M Y'),
            'basis' => $this->basis->label,
            'available' => (string) $this->available,
            'sold' => (string) $this->sold,
            'complimentary' => (string) $this->complimentary,
            'private_occupancy' => $this->private_occupancy === null ? '—' : number_format((float) $this->private_occupancy, 2),
            'dorm_occupancy' => $this->dorm_occupancy === null ? '—' : number_format((float) $this->dorm_occupancy, 2),
            'occupancy' => number_format((float) $this->occupancy, 2),
            'adr' => number_format((float) $this->adr, 2),
            'revpar' => number_format((float) $this->revpar, 2),
            'pax' => (string) $this->pax,
            'room_charges' => number_format((float) $this->room_charges, 2),
            'extra_charges' => number_format((float) $this->extra_charges, 2),
            'tax' => number_format((float) $this->tax, 2),
            'receipts' => $this->receipts === null ? '—' : number_format((float) $this->receipts, 2),
            'arrivals' => (string) $this->arrivals,
            'departures' => (string) $this->departures,
            'day_use' => (string) $this->day_use,
            'no_shows' => $this->no_shows === null ? '—' : (string) $this->no_shows,
            'house_use' => (string) $this->house_use,
            'out_of_order' => (string) $this->out_of_order,
            'food_revenue' => number_format((float) $this->food_revenue, 2),
            'other_revenue' => number_format((float) $this->other_revenue, 2),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            'date' => $this->date,
            'basis' => $this->basis->label,
            'available' => $this->available,
            'sold' => $this->sold,
            'complimentary' => $this->complimentary,
            'private_occupancy' => $this->private_occupancy === null ? '' : round((float) $this->private_occupancy, 2),
            'dorm_occupancy' => $this->dorm_occupancy === null ? '' : round((float) $this->dorm_occupancy, 2),
            'occupancy' => round((float) $this->occupancy, 2),
            'adr' => round((float) $this->adr, 2),
            'revpar' => round((float) $this->revpar, 2),
            'pax' => $this->pax,
            'room_charges' => round((float) $this->room_charges, 2),
            'extra_charges' => round((float) $this->extra_charges, 2),
            'tax' => round((float) $this->tax, 2),
            'receipts' => $this->receipts === null ? '' : round((float) $this->receipts, 2),
            'arrivals' => $this->arrivals,
            'departures' => $this->departures,
            'day_use' => $this->day_use,
            'no_shows' => $this->no_shows ?? '',
            'house_use' => $this->house_use,
            'out_of_order' => $this->out_of_order,
            'food_revenue' => round((float) $this->food_revenue, 2),
            'other_revenue' => round((float) $this->other_revenue, 2),
        ];
    }
}
