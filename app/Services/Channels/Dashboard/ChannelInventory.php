<?php

namespace App\Services\Channels\Dashboard;

use App\Data\Channels\Dashboard\InventoryChannelData;
use App\Data\Channels\Dashboard\InventoryCheckData;
use App\Data\Channels\Dashboard\InventoryDayData;
use App\Data\Channels\Dashboard\InventoryDifferenceData;
use App\Data\Channels\Dashboard\InventoryGridData;
use App\Data\Channels\Dashboard\InventoryPlanData;
use App\Data\Channels\Dashboard\InventoryRoomData;
use App\Enums\ChannelConnectionStatus;
use App\Models\ChannelOtaMapping;
use App\Models\ChannelProperty;
use App\Models\ChannelRatePlanMapping;
use App\Models\ChannelRoomTypeMapping;
use App\Models\Property;
use App\Models\RoomType;
use App\Services\Channels\ChannelAriValues;
use App\Services\Channels\ChannelAriWindow;
use App\Services\Channels\ChannelCapability;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The inventory grid: what estatell sends the channels, and where the channel manager holds something else.
 */
class ChannelInventory
{
    /** The dates on one screen. */
    public const DAYS = 14;

    /** The seconds one read of the channel manager is kept, so a property is read once a minute at most. */
    private const CHECK_SECONDS = 60;

    /** @var array<string, string> The grid field by the name the channel manager gives it. */
    private const FIELDS = [
        'stop_sell' => 'stopSell',
        'closed_to_arrival' => 'closedToArrival',
        'closed_to_departure' => 'closedToDeparture',
        'min_stay_arrival' => 'minStay',
        'max_stay' => 'maxStay',
    ];

    public function __construct(
        private ChannelAriValues $values,
        private ChannelAriWindow $window,
        private ChannelCapability $capability,
        private ChannelDriverManager $drivers,
    ) {}

    /**
     * The first date of the screen: the one asked for, kept inside the dates channels are sent.
     */
    public function firstDate(Property $property, ?string $from): CarbonImmutable
    {
        [$first, $last] = $this->window->forProperty($property);
        $date = $from === null ? $first : CarbonImmutable::parse($from)->startOfDay();

        return $date->max($first)->min($last->subDays(self::DAYS - 1));
    }

    public function grid(Property $property, CarbonImmutable $from): InventoryGridData
    {
        $to = $from->addDays(self::DAYS - 1);
        $dates = array_map(fn (int $day): string => $from->addDays($day)->toDateString(), range(0, self::DAYS - 1));
        $channelProperty = $property->channelProperty;

        if ($channelProperty === null) {
            return new InventoryGridData($from->toDateString(), $dates, []);
        }

        $currency = $property->settings->currency->getCurrencyCode();
        $plans = $this->plans($channelProperty)->groupBy('room_type_id');
        $roomTypes = RoomType::query()->whereKey($this->rooms($channelProperty)->pluck('room_type_id')->all())->get()->sortBy(['position', 'id'])->values();
        $available = $this->values->availability($roomTypes, $from, $to);
        $rooms = [];

        foreach ($roomTypes as $roomType) {
            $rows = [];

            foreach ($plans->get($roomType->id, collect())->sortBy(fn (ChannelRatePlanMapping $mapping): int => $mapping->ratePlan->position) as $mapping) {
                $values = $this->values->restrictions($mapping->ratePlan, $roomType, $from, $to, $currency, $mapping->sell_mode);
                $rows[] = new InventoryPlanData(
                    id: $mapping->rate_plan_id,
                    name: $mapping->ratePlan->name,
                    adults: $this->capability->channelAdults($roomType),
                    days: array_map(fn (string $date): InventoryDayData => $this->day($values[$date]), $dates),
                    channels: $this->channels($mapping),
                );
            }

            $rooms[] = new InventoryRoomData(
                id: $roomType->id,
                name: $roomType->name,
                available: array_map(fn (string $date): ?int => $available[$roomType->id][$date]['availability'] ?? null, $dates),
                plans: $rows,
            );
        }

        return new InventoryGridData($from->toDateString(), $dates, $rooms);
    }

    /**
     * Compare the grid with what the channel manager holds. Only the estatell team gets the value it holds
     * (`$withValues`). A value it does not hold is a difference, and holding nothing at all is a check that did not work.
     * Null when the property is not on the channel manager.
     */
    public function check(Property $property, CarbonImmutable $from, bool $withValues): ?InventoryCheckData
    {
        $channelProperty = $property->channelProperty;

        if ($channelProperty === null) {
            return null;
        }

        $held = $this->held($channelProperty, $from, $from->addDays(self::DAYS - 1));

        if (! $held['ok']) {
            return new InventoryCheckData(false, $held['at'], []);
        }

        $grid = $this->grid($property, $from);
        $roomIds = $this->rooms($channelProperty)->pluck('external_room_type_id', 'room_type_id');
        $planIds = $this->plans($channelProperty)->mapWithKeys(fn (ChannelRatePlanMapping $mapping): array => ["{$mapping->room_type_id}:{$mapping->rate_plan_id}" => $mapping->external_rate_plan_id]);
        $differences = [];

        foreach ($grid->rooms as $room) {
            foreach ($grid->dates as $index => $date) {
                $theirs = $held['availability'][$roomIds[$room->id]][$date] ?? null;

                if ($room->available[$index] !== null && ($theirs === null || (int) $theirs !== $room->available[$index])) {
                    $differences["{$room->id}:0:{$date}:available"] = $theirs === null ? __('Missing') : (string) $theirs;
                }

                foreach ($room->plans as $plan) {
                    $day = $held['restrictions'][$planIds["{$room->id}:{$plan->id}"]][$date] ?? null;

                    foreach ($day === null ? $this->missing($plan->days[$index]) : $this->differences($plan->days[$index], $day) as $field => $value) {
                        $differences["{$room->id}:{$plan->id}:{$date}:{$field}"] = $value;
                    }
                }
            }
        }

        return new InventoryCheckData(true, $held['at'], array_map(
            fn (string $key): InventoryDifferenceData => new InventoryDifferenceData($key, $withValues ? $differences[$key] : null),
            array_keys($differences),
        ));
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function day(array $value): InventoryDayData
    {
        return new InventoryDayData(
            rate: $value['rate'] ?? (isset($value['rates']) ? end($value['rates'])['rate'] : null),
            stopSell: $value['stop_sell'],
            closedToArrival: $value['closed_to_arrival'],
            closedToDeparture: $value['closed_to_departure'],
            minStay: $value['min_stay_arrival'],
            maxStay: $value['max_stay'],
            rates: isset($value['rates']) ? array_column($value['rates'], 'rate', 'occupancy') : null,
        );
    }

    /**
     * @return list<InventoryChannelData>
     */
    private function channels(ChannelRatePlanMapping $mapping): array
    {
        return array_values($mapping->otaMappings
            ->unique(fn (ChannelOtaMapping $otaMapping): string => "{$otaMapping->channel_connection_id}:{$otaMapping->occupancy}")
            ->map(fn (ChannelOtaMapping $otaMapping): InventoryChannelData => new InventoryChannelData(
                connectionId: $otaMapping->channel_connection_id,
                name: $otaMapping->connection->otaChannel->name,
                occupancy: $otaMapping->occupancy,
                isLive: $otaMapping->connection->status === ChannelConnectionStatus::Active,
            ))
            ->sortBy([['isLive', 'desc'], ['name', 'asc'], ['occupancy', 'asc']])
            ->all());
    }

    /**
     * A price the channel manager does not hold.
     *
     * @return array<string, string>
     */
    private function missing(InventoryDayData $ours): array
    {
        return $ours->rate === null ? [] : ['rate' => __('Missing')];
    }

    /**
     * @param  array<string, mixed>  $theirs
     * @return array<string, string>
     */
    private function differences(InventoryDayData $ours, array $theirs): array
    {
        $differences = [];

        if ($ours->rate !== null && isset($theirs['rate']) && ! BigDecimal::of($ours->rate)->isEqualTo((string) $theirs['rate'])) {
            $differences['rate'] = (string) $theirs['rate'];
        }

        foreach (self::FIELDS as $key => $field) {
            if (isset($theirs[$key]) && (int) $theirs[$key] !== (int) $ours->{$field}) {
                $differences[$field] = is_bool($theirs[$key]) ? ($theirs[$key] ? __('On') : __('Off')) : (string) $theirs[$key];
            }
        }

        return $differences;
    }

    /**
     * What the channel manager holds, read once a minute at most for each screen of dates.
     *
     * @return array{ok: bool, at: string, availability: array<string, array<string, int>>, restrictions: array<string, array<string, array<string, mixed>>>}
     */
    private function held(ChannelProperty $channelProperty, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Cache::remember("channel-inventory:{$channelProperty->id}:{$from->toDateString()}", self::CHECK_SECONDS, function () use ($channelProperty, $from, $to): array {
            $driver = $this->drivers->forProvider($channelProperty->provider);
            $at = now()->toIso8601String();

            try {
                $availability = $driver->availability($channelProperty->external_property_id, $from->toDateString(), $to->toDateString());
                $restrictions = $driver->restrictions($channelProperty->external_property_id, $from->toDateString(), $to->toDateString());

                return ['ok' => $availability !== [] || $restrictions !== [], 'at' => $at, 'availability' => $availability, 'restrictions' => $restrictions];
            } catch (ChannexRetryLater) {
                return ['ok' => false, 'at' => $at, 'availability' => [], 'restrictions' => []];
            } catch (ChannexRequestFailed $exception) {
                report($exception);

                return ['ok' => false, 'at' => $at, 'availability' => [], 'restrictions' => []];
            }
        });
    }

    /**
     * @return Collection<int, ChannelRoomTypeMapping>
     */
    private function rooms(ChannelProperty $channelProperty): Collection
    {
        return $channelProperty->roomTypeMappings()->whereHas('roomType', fn ($query) => $query->active())->get();
    }

    /**
     * @return Collection<int, ChannelRatePlanMapping>
     */
    private function plans(ChannelProperty $channelProperty): Collection
    {
        return $channelProperty->ratePlanMappings()->whereHas('ratePlan', fn ($query) => $query->active())->with(['ratePlan', 'otaMappings.connection.otaChannel'])->get();
    }
}
