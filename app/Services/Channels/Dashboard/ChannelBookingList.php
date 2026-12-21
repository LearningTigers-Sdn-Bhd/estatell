<?php

namespace App\Services\Channels\Dashboard;

use App\Data\Channels\Dashboard\BookingRevisionData;
use App\Data\Channels\Dashboard\BookingRoomData;
use App\Data\Channels\Dashboard\BookingRowData;
use App\Data\Channels\Dashboard\BookingServiceData;
use App\Data\Channels\Dashboard\BookingTaxData;
use App\Data\Shared\BadgeData;
use App\Enums\ChannelBookingDate;
use App\Enums\RevisionKind;
use App\Enums\Tone;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelRatePlanMapping;
use App\Models\Property;
use App\Services\Channels\ChannelRevisionMapper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * The OTA bookings of the Channel Manager: one row for each booking, as its newest message has it. The hotel's list
 * (`$forHotel`) leaves out messages that are not saved.
 */
class ChannelBookingList
{
    /** Bookings on one page. */
    private const PER_PAGE = 25;

    /** The time zone the Booked date is counted in. */
    private const TIME_ZONE = 'Asia/Kuala_Lumpur';

    public function __construct(private ChannelNames $names, private ChannelRevisionMapper $mapper) {}

    /**
     * `date` picks the date `from` and `to` read: the arrival, or the day the first message came in, in Malaysia time.
     *
     * @param  array{search: string, status: string, channel: string, date: string, from: string, to: string}  $filters
     * @return PaginatedDataCollection<int, BookingRowData>
     */
    public function paginate(?Property $property, bool $forHotel, bool $withLinks, array $filters): PaginatedDataCollection
    {
        $bookings = $this->newest($property, $forHotel)
            ->with(['channelProperty.property', 'reservation.booker'])
            ->when($filters['channel'] !== '', fn (Builder $query) => $query->where('payload->ota_name', $filters['channel']))
            ->when($filters['status'] === 'not_saved', fn (Builder $query) => $query->failed())
            ->when(RevisionKind::tryFrom($filters['status']) !== null, fn (Builder $query) => $query->where('kind', $filters['status']))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $this->search($query, $filters['search'])))
            ->when($filters['from'] !== '' || $filters['to'] !== '', fn (Builder $query) => $this->between($query, ChannelBookingDate::tryFrom($filters['date']) ?? ChannelBookingDate::Arrival, $filters['from'], $filters['to'], $forHotel))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        $revisions = $this->revisions($bookings->getCollection(), $forHotel);
        $plans = $this->plans($bookings->getCollection());
        $names = $this->names->byCode();

        /** @var LengthAwarePaginator<int, BookingRowData> $rows */
        $rows = $bookings->through(fn (ChannelBookingRevision $revision): BookingRowData => $this->row($revision, $revisions, $plans, $names, $forHotel, $withLinks));

        return BookingRowData::collect($rows, PaginatedDataCollection::class);
    }

    /**
     * The OTAs that sent a booking, for the filter.
     *
     * @return list<array{value: string, label: string}>
     */
    public function channels(?Property $property): array
    {
        $names = $this->names->byCode();

        return array_values($this->scoped($property)
            ->selectRaw("distinct payload->>'ota_name' as ota_name")
            ->whereNotNull('payload->ota_name')
            ->orderBy('ota_name')
            ->pluck('ota_name')
            ->map(fn (string $name): array => ['value' => $name, 'label' => $names[$name] ?? $name])
            ->all());
    }

    /**
     * @return Builder<ChannelBookingRevision>
     */
    private function scoped(?Property $property): Builder
    {
        return ChannelBookingRevision::query()->when($property !== null, fn (Builder $query) => $query->whereHas('channelProperty', fn (Builder $query) => $query->where('property_id', $property->id)));
    }

    /**
     * The newest message of each booking. The inner query is scoped to the property too, so one hotel's list never
     * groups every hotel's messages.
     *
     * @return Builder<ChannelBookingRevision>
     */
    private function newest(?Property $property, bool $forHotel): Builder
    {
        $ids = $this->scoped($property)
            ->selectRaw('max(id)')
            ->when($forHotel, fn (Builder $query) => $query->whereNotNull('processed_at'))
            ->groupBy('channel_property_id', 'external_booking_id');

        return $this->scoped($property)->whereIn('id', $ids);
    }

    /**
     * @param  Builder<ChannelBookingRevision>  $query
     */
    private function search(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        $query->whereRaw("payload->>'unique_id' ilike ?", [$like])
            ->orWhereRaw("payload->>'ota_reservation_code' ilike ?", [$like])
            ->orWhereRaw("concat_ws(' ', payload->'customer'->>'name', payload->'customer'->>'surname') ilike ?", [$like])
            ->orWhereHas('reservation', fn (Builder $query) => $query->where('reference', 'ilike', $like));
    }

    /**
     * Bookings whose arrival, or first message, falls on the days from `$from` to `$to` (both included; either may be
     * empty). A hotel counts only saved messages, as its Booked column does.
     *
     * @param  Builder<ChannelBookingRevision>  $query
     */
    private function between(Builder $query, ChannelBookingDate $date, string $from, string $to, bool $forHotel): void
    {
        $saved = $forHotel ? ' and first.processed_at is not null' : '';
        $day = match ($date) {
            ChannelBookingDate::Arrival => "payload->>'arrival_date'",
            ChannelBookingDate::Booked => "(select min(first.created_at) at time zone 'UTC' at time zone '".self::TIME_ZONE."' from channel_booking_revisions as first where first.channel_property_id = channel_booking_revisions.channel_property_id and first.external_booking_id = channel_booking_revisions.external_booking_id{$saved})::date::text",
        };

        $query->when($from !== '', fn (Builder $query) => $query->whereRaw("{$day} >= ?", [$from]))
            ->when($to !== '', fn (Builder $query) => $query->whereRaw("{$day} <= ?", [$to]));
    }

    /**
     * Every message of the bookings on the page, oldest first, by booking.
     *
     * @param  Collection<int, ChannelBookingRevision>  $bookings
     * @return Collection<string, Collection<int, ChannelBookingRevision>>
     */
    private function revisions(Collection $bookings, bool $forHotel): Collection
    {
        return ChannelBookingRevision::query()
            ->whereIn('channel_property_id', $bookings->pluck('channel_property_id')->unique()->all())
            ->whereIn('external_booking_id', $bookings->pluck('external_booking_id')->all())
            ->when($forHotel, fn (Builder $query) => $query->whereNotNull('processed_at'))
            ->oldest('id')
            ->get(['id', 'channel_property_id', 'external_booking_id', 'kind', 'processed_at', 'created_at'])
            ->toBase()
            ->groupBy(fn (ChannelBookingRevision $revision): string => "{$revision->channel_property_id}:{$revision->external_booking_id}");
    }

    /**
     * The rate plan mappings of the bookings' rooms, by the provider's rate plan id.
     *
     * @param  Collection<int, ChannelBookingRevision>  $bookings
     * @return Collection<string, ChannelRatePlanMapping>
     */
    private function plans(Collection $bookings): Collection
    {
        $ids = $bookings->flatMap(fn (ChannelBookingRevision $revision): array => array_column($revision->payload['rooms'] ?? [], 'rate_plan_id'))->filter()->unique()->values()->all();

        return ChannelRatePlanMapping::query()
            ->whereIn('channel_property_id', $bookings->pluck('channel_property_id')->unique()->all())
            ->whereIn('external_rate_plan_id', $ids)
            ->with(['roomType', 'ratePlan'])
            ->get()
            ->toBase()
            ->keyBy(fn (ChannelRatePlanMapping $mapping): string => "{$mapping->channel_property_id}:{$mapping->external_rate_plan_id}");
    }

    /**
     * @param  Collection<string, Collection<int, ChannelBookingRevision>>  $revisions
     * @param  Collection<string, ChannelRatePlanMapping>  $plans
     * @param  array<string, string>  $names
     */
    private function row(ChannelBookingRevision $revision, Collection $revisions, Collection $plans, array $names, bool $forHotel, bool $withLinks): BookingRowData
    {
        $payload = $revision->payload;
        $property = $revision->channelProperty->property;
        $failed = $revision->acknowledged_at === null && $revision->error !== null;
        $guest = trim(($payload['customer']['name'] ?? '').' '.($payload['customer']['surname'] ?? ''));

        return new BookingRowData(
            id: $revision->id,
            propertyCode: $property->code,
            propertyName: $property->name,
            status: $failed && ! $forHotel ? new BadgeData('not_saved', __('Not saved'), Tone::Danger) : BadgeData::fromRevisionKind($revision->kind),
            channel: $names[$payload['ota_name'] ?? ''] ?? (string) ($payload['ota_name'] ?? ''),
            bookingCode: (string) ($payload['unique_id'] ?? $payload['ota_reservation_code'] ?? ''),
            guest: $revision->reservation?->booker->full_name ?? ($guest === '' ? null : $guest),
            arrival: $payload['arrival_date'] ?? null,
            departure: $payload['departure_date'] ?? null,
            amount: isset($payload['amount']) ? (string) $payload['amount'] : null,
            currency: $payload['currency'] ?? null,
            collectedBy: match ($payload['payment_collect'] ?? null) {
                'ota' => __('The OTA'),
                'property' => __('The hotel'),
                default => null,
            },
            otaCommission: $this->mapper->otaCommission($payload),
            arrivalTime: $this->mapper->arrivalTime($payload),
            reservationReference: $revision->reservation?->reference,
            reservationUrl: $withLinks && $revision->reservation !== null ? route('reservations.show', [$property, $revision->reservation], absolute: false) : null,
            receivedAt: $revision->created_at->toIso8601String(),
            bookedAt: ($revisions->get("{$revision->channel_property_id}:{$revision->external_booking_id}")?->first()->created_at ?? $revision->created_at)->toIso8601String(),
            error: $forHotel ? null : $revision->error,
            retry: $failed && ! $forHotel,
            rooms: array_values(array_map(fn (array $room): BookingRoomData => $this->room($room, $plans->get("{$revision->channel_property_id}:".($room['rate_plan_id'] ?? ''))), $payload['rooms'] ?? [])),
            revisions: array_values($revisions->get("{$revision->channel_property_id}:{$revision->external_booking_id}", collect())
                ->map(fn (ChannelBookingRevision $item): BookingRevisionData => new BookingRevisionData($item->id, BadgeData::fromRevisionKind($item->kind), $item->created_at->toIso8601String(), $item->processed_at !== null))
                ->all()),
            services: array_map(fn (array $service): BookingServiceData => new BookingServiceData(...$service), $this->mapper->services($payload)),
            taxes: array_map(fn (array $tax): BookingTaxData => new BookingTaxData(...$tax), $this->mapper->taxes($payload)),
            promotions: $this->mapper->promotions($payload),
        );
    }

    /**
     * @param  array<string, mixed>  $room
     */
    private function room(array $room, ?ChannelRatePlanMapping $mapping): BookingRoomData
    {
        return new BookingRoomData(
            name: $mapping?->roomType->name,
            ratePlan: $mapping?->ratePlan->name,
            arrival: $room['checkin_date'] ?? null,
            departure: $room['checkout_date'] ?? null,
            adults: (int) ($room['occupancy']['adults'] ?? 0),
            children: (int) ($room['occupancy']['children'] ?? 0),
            amount: isset($room['amount']) ? (string) $room['amount'] : null,
            nights: array_map(strval(...), is_array($room['days'] ?? null) ? $room['days'] : []),
        );
    }
}
