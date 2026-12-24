<?php

namespace App\Actions\Rates;

use App\Models\DynamicRateHoliday;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\MarketDateState;
use App\Services\Rates\HolidayFeed;
use App\Services\Rates\HolidayFeedFailed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fills the calendars that have a feed with this year and the next. A year the feed fails on, has nothing for or
 * has less than half of the saved dates for keeps its saved dates. A date that did not change keeps its row, so its reminders are not sent again. Returns how many
 * calendar years were saved. See docs/08-rates/05-market-calendar.md#sync.
 */
class SyncHolidayCalendars
{
    public function __construct(private HolidayFeed $feed, private SendHolidayRates $sendHolidayRates) {}

    public function __invoke(): int
    {
        $thisYear = today('Asia/Kuala_Lumpur')->year;
        $saved = 0;

        foreach (MarketCalendar::query()->whereNotNull('source')->orderBy('id')->get() as $calendar) {
            foreach ([$thisYear, $thisYear + 1] as $year) {
                try {
                    $dates = $this->feed->dates($calendar->source, $year);

                    if ($dates !== []) {
                        $this->save($calendar, $year, $dates);
                        $saved++;
                    }
                } catch (HolidayFeedFailed $exception) {
                    report($exception);
                }
            }
        }

        return $saved;
    }

    /**
     * @param  non-empty-list<array{name: string, starts_on: string, ends_on: string, may_change: bool, states: list<string>}>  $dates
     *
     * @throws HolidayFeedFailed
     */
    private function save(MarketCalendar $calendar, int $year, array $dates): void
    {
        DB::transaction(function () use ($calendar, $year, $dates): void {
            MarketCalendar::query()->lockForUpdate()->findOrFail($calendar->id);

            $old = $calendar->dates()->where('source_year', $year)->with('states')->get()
                ->keyBy(fn (MarketDate $date): string => $this->key(
                    $date->name,
                    $date->starts_on->toDateString(),
                    $date->ends_on->toDateString(),
                    $date->states->map(fn (MarketDateState $state): string => $state->state)->sort()->values()->all(),
                ));

            if (count($dates) * 2 < $old->count()) {
                throw new HolidayFeedFailed('The holiday feed sent only '.count($dates)." of the {$old->count()} saved dates for {$calendar->source?->value} {$year}.");
            }

            $kept = [];
            $created = [];

            foreach ($dates as $row) {
                $key = $this->key($row['name'], $row['starts_on'], $row['ends_on'], $row['states']);

                if (isset($kept[$key])) {
                    continue;
                }

                $date = $old->get($key);

                if ($date === null) {
                    $date = $calendar->dates()->create([
                        'name' => $row['name'],
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                        'may_change' => $row['may_change'],
                        'source_year' => $year,
                    ]);
                    $date->states()->createMany(array_map(fn (string $state): array => ['state' => $state], $row['states']));
                    $created[] = ['id' => $date->id, 'name' => $row['name'], 'states' => collect($row['states'])->sort()->values()->all()];
                } else {
                    $date->update(['may_change' => $row['may_change']]);
                }

                $kept[$key] = $date->id;
            }

            $gone = $old->whereNotIn('id', array_values($kept));

            if ($created !== [] || $gone->isNotEmpty()) {
                $this->moveDynamicRates($gone, $created);
                ($this->sendHolidayRates)($calendar);
            }

            $calendar->dates()->where('source_year', $year)->whereNotIn('id', array_values($kept))->delete();
            $calendar->update(['synced_at' => now()]);
        });
    }

    /**
     * A moved holiday is a new row. The percent a hotel set on the old one goes to the new one with the same name, first
     * to one in the same states. Each new date takes at most one old date.
     *
     * @param  Collection<string, MarketDate>  $gone
     * @param  list<array{id: int, name: string, states: array<int, string>}>  $created
     */
    private function moveDynamicRates(Collection $gone, array $created): void
    {
        $free = collect($created);

        foreach ($gone as $date) {
            $states = $date->states->pluck('state')->sort()->values()->all();
            $sameName = $free->where('name', $date->name);
            $new = $sameName->first(fn (array $row): bool => $row['states'] === $states) ?? $sameName->first();

            if ($new !== null) {
                DynamicRateHoliday::query()->where('market_date_id', $date->id)->update(['market_date_id' => $new['id']]);
                $free = $free->reject(fn (array $row): bool => $row['id'] === $new['id']);
            }
        }
    }

    /**
     * @param  array<int, string>  $states
     */
    private function key(string $name, string $startsOn, string $endsOn, array $states): string
    {
        return implode('|', [$name, $startsOn, $endsOn, ...$states]);
    }
}
