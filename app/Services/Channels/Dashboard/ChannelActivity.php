<?php

namespace App\Services\Channels\Dashboard;

use App\Data\Channels\ChannelAlertData;
use App\Data\Channels\Dashboard\AdminAlertData;
use App\Data\Channels\Dashboard\SentUpdateData;
use App\Data\Shared\BadgeData;
use App\Enums\AriChangeKind;
use App\Enums\ChannelAlertEvent;
use App\Enums\Tone;
use App\Models\ChannelAlert;
use App\Models\ChannelAriChange;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * The Activity page of the Channel Manager: the updates sent to the channels, and the alerts.
 */
class ChannelActivity
{
    /** Updates on one page. */
    private const PER_PAGE = 25;

    /** Closed alerts shown after the open ones. */
    private const CLOSED_ALERTS = 20;

    /** The time zone the filter's days are counted in. */
    private const TIME_ZONE = 'Asia/Kuala_Lumpur';

    /**
     * `$search` matches the room type, the rate plan and, for the estatell team, the property, the error and the task.
     * `$from` and `$to` are the first and last day the updates were made on.
     *
     * @param  string  $status  `waiting`, `sent`, `refused` or empty for all
     * @return PaginatedDataCollection<int, SentUpdateData>
     */
    public function updates(?Property $property, bool $forHotel, string $status, string $search = '', string $from = '', string $to = ''): PaginatedDataCollection
    {
        $changes = ChannelAriChange::query()
            ->when($property !== null, fn (Builder $query) => $query->whereHas('channelProperty', fn (Builder $query) => $query->where('property_id', $property->id)))
            ->tap(fn (Builder $query) => $this->between($query, $from, $to))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $this->search($query, $search, $forHotel)))
            ->when($status === 'sent', fn (Builder $query) => $query->whereNotNull('sent_at'))
            ->when($status === 'waiting', fn (Builder $query) => $query->whereNull('sent_at')->when(! $forHotel, fn (Builder $query) => $query->whereNull('last_error')))
            ->when($status === 'refused' && ! $forHotel, fn (Builder $query) => $query->whereNull('sent_at')->whereNotNull('last_error'))
            ->with(['roomType', 'ratePlan', 'channelProperty.property'])
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        /** @var LengthAwarePaginator<int, SentUpdateData> $rows */
        $rows = $changes->through(fn (ChannelAriChange $change): SentUpdateData => $this->update($change, $forHotel));

        return SentUpdateData::collect($rows, PaginatedDataCollection::class);
    }

    /**
     * The open alerts, newest first, then the last closed ones. `$search` matches the property and the kind of alert.
     *
     * @return list<AdminAlertData>
     */
    public function alerts(?Property $property, string $search = '', string $from = '', string $to = ''): array
    {
        $events = array_map(fn (ChannelAlertEvent $event): string => $event->value, array_filter(
            ChannelAlertEvent::cases(),
            fn (ChannelAlertEvent $event): bool => str_contains(mb_strtolower(BadgeData::fromChannelAlertEvent($event)->label), mb_strtolower($search)),
        ));
        $alerts = fn (): Builder => ChannelAlert::query()
            ->when($property !== null, fn (Builder $query) => $query->whereHas('channelProperty', fn (Builder $query) => $query->where('property_id', $property->id)))
            ->tap(fn (Builder $query) => $this->between($query, $from, $to))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereIn('event', $events)
                ->orWhereHas('channelProperty.property', fn (Builder $query) => $query->whereAny(['name', 'code'], 'ilike', $this->like($search)))))
            ->with('channelProperty.property');

        return array_values($alerts()->open()->latest('id')->get()
            ->concat($alerts()->whereNotNull('resolved_at')->latest('resolved_at')->limit(self::CLOSED_ALERTS)->get())
            ->map(fn (ChannelAlert $alert): AdminAlertData => new AdminAlertData(
                id: $alert->id,
                propertyCode: $alert->channelProperty->property->code,
                propertyName: $alert->channelProperty->property->name,
                event: BadgeData::fromChannelAlertEvent($alert->event),
                detail: ChannelAlertData::fromModel($alert)->detail,
                createdAt: $alert->created_at->toIso8601String(),
                resolvedAt: $alert->resolved_at?->toIso8601String(),
            ))->all());
    }

    /**
     * Keeps the rows made from the first day to the last, in the property's time zone. Either day may be empty.
     *
     * @param  Builder<ChannelAriChange>|Builder<ChannelAlert>  $query
     */
    private function between(Builder $query, string $from, string $to): void
    {
        $query
            ->when($from !== '', fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse($from, self::TIME_ZONE)->startOfDay()->utc()))
            ->when($to !== '', fn (Builder $query) => $query->where('created_at', '<=', CarbonImmutable::parse($to, self::TIME_ZONE)->endOfDay()->utc()));
    }

    /**
     * @param  Builder<ChannelAriChange>  $query
     */
    private function search(Builder $query, string $search, bool $forHotel): void
    {
        $like = $this->like($search);

        $query->whereHas('roomType', fn (Builder $query) => $query->where('name', 'ilike', $like))
            ->orWhereHas('ratePlan', fn (Builder $query) => $query->where('name', 'ilike', $like))
            ->when(! $forHotel, fn (Builder $query) => $query
                ->orWhere('last_error', 'ilike', $like)
                ->orWhere('task_id', 'ilike', $like)
                ->orWhereHas('channelProperty.property', fn (Builder $query) => $query->whereAny(['name', 'code'], 'ilike', $like)));
    }

    private function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    private function update(ChannelAriChange $change, bool $forHotel): SentUpdateData
    {
        return new SentUpdateData(
            id: $change->id,
            propertyCode: $change->channelProperty->property->code,
            propertyName: $change->channelProperty->property->name,
            what: $change->kind === AriChangeKind::Rates ? __('Prices and restrictions') : $change->kind->label(),
            roomType: $change->roomType->name,
            ratePlan: $change->ratePlan?->name,
            dateFrom: $change->date_from->toDateString(),
            dateTo: $change->date_to->toDateString(),
            status: match (true) {
                $change->sent_at !== null => new BadgeData('sent', __('Sent'), Tone::Success),
                $change->last_error !== null && ! $forHotel => new BadgeData('refused', __('Refused'), Tone::Danger),
                default => new BadgeData('waiting', __('Waiting'), Tone::Info),
            },
            at: ($change->sent_at ?? $change->created_at)->toIso8601String(),
            error: $forHotel ? null : $change->last_error,
            taskId: $forHotel ? null : $change->task_id,
            attempts: $forHotel ? null : $change->attempts,
        );
    }
}
