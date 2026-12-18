<?php

namespace App\Services\Channels\Dashboard;

use App\Data\Channels\ChannelAlertData;
use App\Data\Channels\Dashboard\AdminEventData;
use App\Data\Channels\Dashboard\AdminOverviewData;
use App\Data\Channels\Dashboard\AdminPropertyRowData;
use App\Data\Channels\Dashboard\AdminSourceData;
use App\Data\Channels\Dashboard\HotelOverviewData;
use App\Data\Shared\BadgeData;
use App\Enums\ChannelConnectionStatus;
use App\Enums\ChannelDashboardPeriod;
use App\Enums\ChannelPropertyStatus;
use App\Enums\RevisionKind;
use App\Enums\Tone;
use App\Models\ChannelAlert;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelConnection;
use App\Models\ChannelProperty;
use App\Models\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

/**
 * The Channel Manager overview: every property for the estatell team, or the state of one hotel's channels.
 */
class ChannelOverview
{
    /** How many lines Latest shows. */
    private const LATEST = 10;

    /** The time zone the dashboard's days are counted in. */
    private const TIME_ZONE = 'Asia/Kuala_Lumpur';

    public function __construct(private ChannelDashboardChannels $channels, private ChannelNames $names) {}

    /**
     * `$compare` adds the same dates a year earlier to Booking sources.
     */
    public function forAdmin(?Property $property, ChannelDashboardPeriod $period = ChannelDashboardPeriod::Last30Days, bool $compare = false): AdminOverviewData
    {
        $channelProperties = $this->channelProperties($property);
        $ids = $channelProperties->modelKeys();
        $rows = array_values($channelProperties->map($this->propertyRow(...))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->all());
        [$from, $to] = $period->range(CarbonImmutable::now(self::TIME_ZONE));

        return new AdminOverviewData(
            properties: count($rows),
            live: array_sum(array_map(fn (AdminPropertyRowData $row): int => count($row->live), $rows)),
            needAction: (int) $channelProperties->sum('open_alerts') + (int) $channelProperties->sum('failed_bookings'),
            bookingsToday: ChannelBookingRevision::query()->whereIn('channel_property_id', $ids)->where('kind', RevisionKind::New)->where('created_at', '>=', now(self::TIME_ZONE)->startOfDay()->utc())->count(),
            rows: $rows,
            latest: $this->latest($ids),
            sources: $this->sources($ids, $from, $to, $compare),
            period: $period,
            sourcesFrom: $from->toDateString(),
            sourcesTo: $to->toDateString(),
            compare: $compare,
        );
    }

    public function forHotel(Property $property): HotelOverviewData
    {
        $channelProperty = $this->channelProperties($property)->first();
        $channels = $channelProperty === null ? [] : $this->channels->forHotel($channelProperty);
        $isLive = $channelProperty !== null && $channelProperty->connections->contains('status', ChannelConnectionStatus::Active);
        $isHeld = $isLive && ($channelProperty->status !== ChannelPropertyStatus::Synced || $channelProperty->last_error !== null);

        [$title, $description, $tone] = match (true) {
            ! $isLive => [__('Your channels are being connected'), __('The estatell team connects each channel and checks the rooms and prices first.'), Tone::Info],
            $isHeld => [__('Some updates are waiting'), __('The estatell team can see this. Your rooms and prices here are safe.'), Tone::Warning],
            $channelProperty->getAttribute('waiting_changes') > 0 => [__('Sending your latest changes'), __('Changes to rooms, prices and restrictions are sent within a minute.'), Tone::Info],
            default => [__('All channels are up to date'), __('Changes to rooms, prices and restrictions are sent within a minute.'), Tone::Success],
        };

        return new HotelOverviewData($title, $description, $tone, $channelProperty?->changes_sent_at?->toIso8601String(), $channels);
    }

    /**
     * @return Collection<int, ChannelProperty>
     */
    private function channelProperties(?Property $property): Collection
    {
        return ChannelProperty::query()
            ->when($property !== null, fn ($query) => $query->where('property_id', $property->id))
            ->with(['property', 'connections.otaChannel'])
            ->withCount([
                'alerts as open_alerts' => fn ($query) => $query->open(),
                'bookingRevisions as failed_bookings' => fn ($query) => $query->failed(),
                'ariChanges as waiting_changes' => fn ($query) => $query->waiting(),
            ])
            ->get();
    }

    private function propertyRow(ChannelProperty $channelProperty): AdminPropertyRowData
    {
        [$live, $rest] = $channelProperty->connections->sortBy('id')->partition(fn (ChannelConnection $connection): bool => $connection->status === ChannelConnectionStatus::Active);
        $alerts = (int) $channelProperty->getAttribute('open_alerts') + (int) $channelProperty->getAttribute('failed_bookings');

        return new AdminPropertyRowData(
            code: $channelProperty->property->code,
            name: $channelProperty->property->name,
            live: array_values($live->map(fn (ChannelConnection $connection): string => $connection->otaChannel->name)->all()),
            notFinished: $rest->count(),
            lastSentAt: $channelProperty->changes_sent_at?->toIso8601String(),
            status: match (true) {
                $channelProperty->status !== ChannelPropertyStatus::Synced => BadgeData::fromChannelPropertyStatus($channelProperty->status),
                $alerts > 0 => new BadgeData('alerts', trans_choice(':count alert|:count alerts', $alerts), Tone::Danger),
                $channelProperty->last_error !== null => new BadgeData('delayed', __('Sending delayed'), Tone::Warning),
                $live->isEmpty() => new BadgeData('not_finished', __('Not finished'), Tone::Info),
                default => new BadgeData('ok', __('OK'), Tone::Success),
            },
        );
    }

    /**
     * The new OTA bookings from the first day to the last, counted and summed by OTA and currency. `$compare` adds each
     * OTA's bookings on the same dates a year earlier, and lists an OTA that only had bookings then.
     *
     * @param  array<int, int>  $ids
     * @return list<AdminSourceData>
     */
    private function sources(array $ids, CarbonImmutable $from, CarbonImmutable $to, bool $compare): array
    {
        $names = $this->names->byCode();
        $groups = $this->sourceGroups($ids, $from, $to);
        $lastYear = $compare ? $this->sourceGroups($ids, $from->subYear(), $to->subYear()) : collect();
        $total = (int) $groups->sum('bookings');
        $key = fn (object $group): string => ($group->ota_name ?? '').'|'.($group->currency ?? '');
        $earlier = $lastYear->keyBy($key);
        $onlyLastYear = $lastYear->reject(fn (object $group): bool => $groups->contains(fn (object $now): bool => $key($now) === $key($group)))
            ->map(fn (object $group): object => (object) ['ota_name' => $group->ota_name, 'currency' => $group->currency, 'bookings' => 0, 'amount' => '0']);

        return array_values($groups->concat($onlyLastYear)->map(fn (object $group): AdminSourceData => new AdminSourceData(
            name: $names[$group->ota_name ?? ''] ?? ($group->ota_name ?? __('Unknown')),
            bookings: (int) $group->bookings,
            amount: $this->money($group->amount),
            currency: $group->currency,
            share: $total === 0 ? 0 : (int) round(100 * $group->bookings / $total),
            lastYearBookings: $compare ? (int) ($earlier[$key($group)]->bookings ?? 0) : null,
            lastYearAmount: $compare ? $this->money($earlier[$key($group)]->amount ?? '0') : null,
        ))->all());
    }

    /**
     * @param  array<int, int>  $ids
     * @return BaseCollection<int, object{ota_name: ?string, currency: ?string, bookings: int, amount: string}>
     */
    private function sourceGroups(array $ids, CarbonImmutable $from, CarbonImmutable $to): BaseCollection
    {
        return ChannelBookingRevision::query()
            ->whereIn('channel_property_id', $ids)
            ->where('kind', RevisionKind::New)
            ->whereBetween('created_at', [$from->startOfDay()->utc(), $to->endOfDay()->utc()])
            ->selectRaw("payload->>'ota_name' as ota_name, payload->>'currency' as currency, count(*) as bookings, coalesce(sum((payload->>'amount')::numeric), 0) as amount")
            ->groupByRaw("payload->>'ota_name', payload->>'currency'")
            ->orderByDesc('bookings')
            ->toBase()
            ->get();
    }

    private function money(string|int|float $amount): string
    {
        return (string) BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<AdminEventData>
     */
    private function latest(array $ids): array
    {
        $names = $this->names->byCode();
        $bookings = ChannelBookingRevision::query()->whereIn('channel_property_id', $ids)->with('channelProperty.property')->latest('id')->limit(self::LATEST)->get()
            ->map(fn (ChannelBookingRevision $revision): AdminEventData => new AdminEventData(
                at: $revision->created_at->toIso8601String(),
                ota: isset($revision->payload['ota_name']) ? ($names[$revision->payload['ota_name']] ?? $revision->payload['ota_name']) : null,
                propertyCode: $revision->channelProperty->property->code,
                propertyName: $revision->channelProperty->property->name,
                badge: BadgeData::fromRevisionKind($revision->kind),
                text: (string) ($revision->payload['unique_id'] ?? ''),
            ));
        $alerts = ChannelAlert::query()->whereIn('channel_property_id', $ids)->open()->with('channelProperty.property')->latest('id')->limit(self::LATEST)->get()
            ->map(fn (ChannelAlert $alert): AdminEventData => new AdminEventData(
                at: $alert->created_at->toIso8601String(),
                ota: null,
                propertyCode: $alert->channelProperty->property->code,
                propertyName: $alert->channelProperty->property->name,
                badge: BadgeData::fromChannelAlertEvent($alert->event),
                text: (string) ChannelAlertData::fromModel($alert)->detail,
            ));

        return array_values($bookings->toBase()->merge($alerts)->sortByDesc('at')->take(self::LATEST)->all());
    }
}
