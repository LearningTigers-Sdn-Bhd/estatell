<?php

namespace App\Data\Reports;

use App\Models\DailyStatistic;
use App\Services\NightAudit\StatisticsFigures;
use App\Services\Reports\ReportFigures;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\Hidden;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\Hidden as HiddenFromTypeScript;

/**
 * One row of the Occupancy report: one business date. The property names are the column keys of
 * `ReportKey::Occupancy`. `key` is the date. `available` and `sold` count rooms and beds as one unit each, like the
 * occupancy figure. `complimentary` is the part of `sold` on a complimentary rate plan, which ADR leaves out; it is not
 * a column and is not sent to the page. `live` is true for the open business date, which is not closed yet.
 * The private or dorm occupancy is null when the date has none on sale; `private_rooms` and
 * `dorm_beds` are the two parts of `sold`, and `dorm_available` the beds in `available`, for the totals.
 */
class OccupancyRow extends Data implements ReportRow
{
    public function __construct(
        public string $key,
        public string $date,
        public bool $live,
        public int $available,
        public int $sold,
        public string $occupancy,
        public string $adr,
        public string $revpar,
        public string $revenue,
        public int $day_use_sold,
        public string $day_use_revenue,
        public int $arrivals,
        public int $departures,
        public int $noshows,
        public int $guests,
        #[Hidden, HiddenFromTypeScript]
        public int $complimentary = 0,
        public ?string $private_occupancy = null,
        public ?string $dorm_occupancy = null,
        #[Hidden, HiddenFromTypeScript]
        public int $dorm_available = 0,
        public int $checkin_rooms = 0,
        public int $checkin_pax = 0,
        public int $checkout_rooms = 0,
        public int $checkout_pax = 0,
        public int $staying_rooms = 0,
        public int $staying_pax = 0,
        public int $pax = 0,
        public int $private_rooms = 0,
        public int $private_pax = 0,
        public int $dorm_beds = 0,
        public int $breakfast_pax = 0,
        public int $no_breakfast_pax = 0,
        public int $lunch_pax = 0,
        public int $dinner_pax = 0,
    ) {}

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        $date = CarbonImmutable::parse($this->date)->format('j M Y');

        return [
            'date' => $this->live ? "{$date} (".__('live').')' : $date,
            'available' => (string) $this->available,
            'sold' => (string) $this->sold,
            'checkin_rooms' => (string) $this->checkin_rooms,
            'checkin_pax' => (string) $this->checkin_pax,
            'checkout_rooms' => (string) $this->checkout_rooms,
            'checkout_pax' => (string) $this->checkout_pax,
            'staying_rooms' => (string) $this->staying_rooms,
            'staying_pax' => (string) $this->staying_pax,
            'pax' => (string) $this->pax,
            'private_rooms' => (string) $this->private_rooms,
            'private_pax' => (string) $this->private_pax,
            'dorm_beds' => (string) $this->dorm_beds,
            'private_occupancy' => $this->private_occupancy === null ? '—' : number_format((float) $this->private_occupancy, 2),
            'dorm_occupancy' => $this->dorm_occupancy === null ? '—' : number_format((float) $this->dorm_occupancy, 2),
            'occupancy' => number_format((float) $this->occupancy, 2),
            'breakfast_pax' => (string) $this->breakfast_pax,
            'no_breakfast_pax' => (string) $this->no_breakfast_pax,
            'lunch_pax' => (string) $this->lunch_pax,
            'dinner_pax' => (string) $this->dinner_pax,
            'adr' => number_format((float) $this->adr, 2),
            'revpar' => number_format((float) $this->revpar, 2),
            'revenue' => number_format((float) $this->revenue, 2),
            'day_use_sold' => (string) $this->day_use_sold,
            'day_use_revenue' => number_format((float) $this->day_use_revenue, 2),
            'arrivals' => (string) $this->arrivals,
            'departures' => (string) $this->departures,
            'noshows' => (string) $this->noshows,
            'guests' => (string) $this->guests,
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            'date' => $this->live ? "{$this->date} (".__('live').')' : $this->date,
            'available' => $this->available,
            'sold' => $this->sold,
            'checkin_rooms' => $this->checkin_rooms,
            'checkin_pax' => $this->checkin_pax,
            'checkout_rooms' => $this->checkout_rooms,
            'checkout_pax' => $this->checkout_pax,
            'staying_rooms' => $this->staying_rooms,
            'staying_pax' => $this->staying_pax,
            'pax' => $this->pax,
            'private_rooms' => $this->private_rooms,
            'private_pax' => $this->private_pax,
            'dorm_beds' => $this->dorm_beds,
            'private_occupancy' => $this->private_occupancy === null ? '' : round((float) $this->private_occupancy, 2),
            'dorm_occupancy' => $this->dorm_occupancy === null ? '' : round((float) $this->dorm_occupancy, 2),
            'occupancy' => round((float) $this->occupancy, 2),
            'breakfast_pax' => $this->breakfast_pax,
            'no_breakfast_pax' => $this->no_breakfast_pax,
            'lunch_pax' => $this->lunch_pax,
            'dinner_pax' => $this->dinner_pax,
            'adr' => round((float) $this->adr, 2),
            'revpar' => round((float) $this->revpar, 2),
            'revenue' => round((float) $this->revenue, 2),
            'day_use_sold' => $this->day_use_sold,
            'day_use_revenue' => round((float) $this->day_use_revenue, 2),
            'arrivals' => $this->arrivals,
            'departures' => $this->departures,
            'noshows' => $this->noshows,
            'guests' => $this->guests,
        ];
    }

    /**
     * A closed date, from its `daily_statistics` row and the guests who slept there (`GuestNightCounts`).
     *
     * @param  array{checkin_rooms: int, checkin_pax: int, checkout_rooms: int, checkout_pax: int, staying_rooms: int, staying_pax: int, pax: int, private_pax: int, breakfast_pax: int, lunch_pax: int, dinner_pax: int}  $guests
     */
    public static function fromStatistic(DailyStatistic $statistic, Money $revenue, array $guests): self
    {
        return new self(
            key: $statistic->business_date->toDateString(),
            date: $statistic->business_date->toDateString(),
            live: false,
            available: $statistic->rooms_available + $statistic->beds_available,
            sold: $statistic->rooms_sold + $statistic->beds_sold,
            occupancy: $statistic->occupancy,
            adr: $statistic->adr,
            revpar: $statistic->revpar,
            revenue: (string) $revenue->getAmount(),
            day_use_sold: $statistic->day_use_sold,
            day_use_revenue: $statistic->day_use_revenue,
            arrivals: $statistic->arrivals,
            departures: $statistic->departures,
            noshows: $statistic->no_shows,
            guests: $statistic->in_house_guests,
            complimentary: $statistic->complimentary_sold,
            private_occupancy: ReportFigures::percentOrNull($statistic->rooms_sold, $statistic->rooms_available),
            dorm_occupancy: ReportFigures::percentOrNull($statistic->beds_sold, $statistic->beds_available),
            dorm_available: $statistic->beds_available,
            private_rooms: $statistic->rooms_sold,
            dorm_beds: $statistic->beds_sold,
            checkin_rooms: $guests['checkin_rooms'],
            checkin_pax: $guests['checkin_pax'],
            checkout_rooms: $guests['checkout_rooms'],
            checkout_pax: $guests['checkout_pax'],
            staying_rooms: $guests['staying_rooms'],
            staying_pax: $guests['staying_pax'],
            pax: $guests['pax'],
            private_pax: $guests['private_pax'],
            breakfast_pax: $guests['breakfast_pax'],
            no_breakfast_pax: $guests['pax'] - $guests['breakfast_pax'],
            lunch_pax: $guests['lunch_pax'],
            dinner_pax: $guests['dinner_pax'],
        );
    }

    /**
     * The open business date, from the figures `StatisticsCalculator` works out now.
     *
     * @param  array{checkin_rooms: int, checkin_pax: int, checkout_rooms: int, checkout_pax: int, staying_rooms: int, staying_pax: int, pax: int, private_pax: int, breakfast_pax: int, lunch_pax: int, dinner_pax: int}  $guests
     */
    public static function fromFigures(CarbonImmutable $date, StatisticsFigures $figures, Money $revenue, array $guests): self
    {
        return new self(
            key: $date->toDateString(),
            date: $date->toDateString(),
            live: true,
            available: $figures->roomsAvailable + $figures->bedsAvailable,
            sold: $figures->roomsSold + $figures->bedsSold,
            occupancy: $figures->occupancy,
            adr: (string) $figures->adr->getAmount(),
            revpar: (string) $figures->revpar->getAmount(),
            revenue: (string) $revenue->getAmount(),
            day_use_sold: $figures->dayUseSold,
            day_use_revenue: (string) $figures->dayUseRevenue->getAmount(),
            arrivals: $figures->arrivals,
            departures: $figures->departures,
            noshows: $figures->noShows,
            guests: $figures->inHouseGuests,
            complimentary: $figures->complimentarySold,
            private_occupancy: ReportFigures::percentOrNull($figures->roomsSold, $figures->roomsAvailable),
            dorm_occupancy: ReportFigures::percentOrNull($figures->bedsSold, $figures->bedsAvailable),
            dorm_available: $figures->bedsAvailable,
            private_rooms: $figures->roomsSold,
            dorm_beds: $figures->bedsSold,
            checkin_rooms: $guests['checkin_rooms'],
            checkin_pax: $guests['checkin_pax'],
            checkout_rooms: $guests['checkout_rooms'],
            checkout_pax: $guests['checkout_pax'],
            staying_rooms: $guests['staying_rooms'],
            staying_pax: $guests['staying_pax'],
            pax: $guests['pax'],
            private_pax: $guests['private_pax'],
            breakfast_pax: $guests['breakfast_pax'],
            no_breakfast_pax: $guests['pax'] - $guests['breakfast_pax'],
            lunch_pax: $guests['lunch_pax'],
            dinner_pax: $guests['dinner_pax'],
        );
    }
}
