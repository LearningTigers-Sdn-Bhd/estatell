<?php

namespace App\Services\Rates;

use App\Enums\HolidaySource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Reads Malaysian public and school holidays from the Malaysia Holiday API (no key needed). One bad row refuses the
 * whole answer, so a broken feed never half-replaces the saved dates. See docs/08-rates/05-market-calendar.md#sync.
 */
class HolidayFeed
{
    /** The feed's state codes and the names `properties.state_code` stores (`MalaysianStates`). */
    private const array STATES = [
        'JHR' => 'Johor', 'KDH' => 'Kedah', 'KTN' => 'Kelantan', 'MLK' => 'Melaka', 'NSN' => 'Negeri Sembilan',
        'PHG' => 'Pahang', 'PRK' => 'Perak', 'PLS' => 'Perlis', 'PNG' => 'Pulau Pinang', 'SBH' => 'Sabah',
        'SWK' => 'Sarawak', 'SGR' => 'Selangor', 'TRG' => 'Terengganu',
        'KUL' => 'Kuala Lumpur', 'LBN' => 'Labuan', 'PJY' => 'Putrajaya',
    ];

    /**
     * The dates the feed lists under a year. A date for every state has no states.
     *
     * @return list<array{name: string, starts_on: string, ends_on: string, may_change: bool, states: list<string>}>
     *
     * @throws HolidayFeedFailed
     */
    public function dates(HolidaySource $source, int $year): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('services.malaysia_holiday.base_url'), '/').'/')
                ->acceptJson()
                ->timeout(15)
                ->retry(2, 500, throw: false)
                ->get($source->path(), ['year' => $year]);
        } catch (ConnectionException $exception) {
            throw new HolidayFeedFailed("The holiday feed could not be reached for {$source->value} {$year}.", previous: $exception);
        }

        $body = $response->json();

        if (! $response->successful() || ! is_array($body)) {
            throw new HolidayFeedFailed("The holiday feed answered {$response->status()} for {$source->value} {$year}.");
        }

        $start = $source === HolidaySource::MalaysiaPublicHolidays ? 'date' : 'start_date';
        $end = $source === HolidaySource::MalaysiaPublicHolidays ? 'date' : 'end_date';

        $validator = Validator::make($body, [
            'data' => ['present', 'array', 'list'],
            'data.*.name' => ['required', 'string', 'max:255'],
            "data.*.{$start}" => ['required', 'date_format:Y-m-d'],
            "data.*.{$end}" => ['required', 'date_format:Y-m-d', "after_or_equal:data.*.{$start}"],
            'data.*.state_codes' => ['required', 'array', 'list'],
            'data.*.state_codes.*' => ['required', 'string', Rule::in(array_keys(self::STATES))],
            'data.*.is_subject_to_change' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            throw new HolidayFeedFailed("The holiday feed sent an unexpected answer for {$source->value} {$year}: {$validator->errors()->first()}");
        }

        $dates = [];

        foreach ($validator->validated()['data'] as $row) {
            $states = array_map(fn (string $code): string => self::STATES[$code], array_unique($row['state_codes']));
            sort($states);

            $dates[] = [
                'name' => $row['name'],
                'starts_on' => $row[$start],
                'ends_on' => $row[$end],
                'may_change' => (bool) ($row['is_subject_to_change'] ?? false),
                'states' => count($states) === count(self::STATES) ? [] : $states,
            ];
        }

        return $dates;
    }
}
