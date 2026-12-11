<?php

namespace App\Services\Channels\Dashboard;

use App\Data\Channels\ChannelAlertData;
use App\Data\Channels\Dashboard\AdminAlertData;
use App\Data\Channels\Dashboard\SentUpdateData;
use App\Data\Shared\BadgeData;
use App\Enums\AriChangeKind;
use App\Enums\Tone;
use App\Models\ChannelAlert;
use App\Models\ChannelAriChange;
use App\Models\Property;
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

    /**
     * @param  string  $status  `waiting`, `sent`, `refused` or empty for all
     * @return PaginatedDataCollection<int, SentUpdateData>
     */
    public function updates(?Property $property, bool $forHotel, string $status): PaginatedDataCollection
    {
        $changes = ChannelAriChange::query()
            ->when($property !== null, fn (Builder $query) => $query->whereHas('channelProperty', fn (Builder $query) => $query->where('property_id', $property->id)))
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
     * The open alerts, newest first, then the last closed ones.
     *
     * @return list<AdminAlertData>
     */
    public function alerts(?Property $property): array
    {
        $alerts = fn (): Builder => ChannelAlert::query()
            ->when($property !== null, fn (Builder $query) => $query->whereHas('channelProperty', fn (Builder $query) => $query->where('property_id', $property->id)))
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
