<?php

namespace App\Services\Notifications;

use App\Data\Notifications\GuestEmailCopyData;
use App\Data\Notifications\GuestEmailSendRowData;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailStatus;
use App\Models\GuestEmailSend;
use App\Models\Property;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The guest emails a property sent: on a reservation's Emails tab and in Log › Sent emails, newest first.
 * See docs/38-guest-emails/04-sent-emails.md.
 */
class SentGuestEmails
{
    public const int PER_PAGE = 25;

    /**
     * Every email of one reservation. A booking has few, so they are not paginated.
     *
     * @return list<GuestEmailSendRowData>
     */
    public function forReservation(Reservation $reservation): array
    {
        $timeZone = $this->timeZone($reservation->property);

        return array_values(GuestEmailSend::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->with(GuestEmailSendRowData::RELATIONS)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (GuestEmailSend $send): GuestEmailSendRowData => GuestEmailSendRowData::fromModel($send, $timeZone))
            ->all());
    }

    public function reservationHasAny(Reservation $reservation): bool
    {
        return GuestEmailSend::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->exists();
    }

    /**
     * All the property's emails, with search, filters and pagination from the URL. Dates are the property's days.
     *
     * @return LengthAwarePaginator<int, GuestEmailSendRowData>
     */
    public function paginate(Property $property, Request $request): LengthAwarePaginator
    {
        $timeZone = $this->timeZone($property);

        $page = QueryBuilder::for(GuestEmailSend::query()->where('property_id', $property->id), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $this->search($query, $search)),
                AllowedFilter::callback('status', fn (Builder $query, string $status) => $this->status($query, $status)),
                AllowedFilter::exact('email'),
                AllowedFilter::callback('from', fn (Builder $query, string $date) => $query->where('sent_at', '>=', CarbonImmutable::parse($date, $timeZone)->startOfDay()->utc())),
                AllowedFilter::callback('to', fn (Builder $query, string $date) => $query->where('sent_at', '<=', CarbonImmutable::parse($date, $timeZone)->endOfDay()->utc())),
            )
            ->allowedSorts('sent_at')
            ->defaultSort('-sent_at')
            ->with(GuestEmailSendRowData::RELATIONS)
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $page->setCollection($page->getCollection()->map(fn (GuestEmailSend $send): GuestEmailSendRowData => GuestEmailSendRowData::fromModel($send, $timeZone)));

        return $page;
    }

    /**
     * One email as the guest got it, or null when it is not the property's (or not the reservation's, when given).
     */
    public function copy(Property $property, int $id, ?Reservation $reservation = null): ?GuestEmailCopyData
    {
        $send = GuestEmailSend::query()
            ->where('property_id', $property->id)
            ->when($reservation !== null, fn (Builder $query) => $query->where('reservation_id', $reservation?->id))
            ->with(GuestEmailSendRowData::RELATIONS)
            ->find($id);

        return $send === null ? null : GuestEmailCopyData::fromModel($send, $this->timeZone($property));
    }

    /**
     * The statuses the status filter offers: the delivery statuses, then the ones an email has before it leaves.
     *
     * @return list<array{value: string, label: string}>
     */
    public function statusOptions(): array
    {
        return [
            ...MailStatus::options(),
            ...array_map(
                fn (GuestEmailSendStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
                [GuestEmailSendStatus::Queued, GuestEmailSendStatus::Skipped],
            ),
        ];
    }

    /**
     * An email address matches the first recipient exactly (blind index); anything else matches part of the subject.
     *
     * @param  Builder<Model>  $query
     */
    private function search(Builder $query, string $search): void
    {
        $search = trim($search);

        if (filter_var($search, FILTER_VALIDATE_EMAIL) !== false) {
            $query->whereBlind('recipient', GuestEmailSend::RECIPIENT_INDEX, $search);

            return;
        }

        $query->whereLike('subject', "%{$search}%");
    }

    /**
     * The status shown: the mail log row's once linked, else the copy's own.
     *
     * @param  Builder<Model>  $query
     */
    private function status(Builder $query, string $status): void
    {
        $query->where(fn (Builder $either) => $either
            ->whereHas('mailEvent', fn (Builder $event) => $event->where('status', $status))
            ->orWhere(fn (Builder $own) => $own->whereNull('mail_event_id')->where('status', $status)));
    }

    private function timeZone(Property $property): string
    {
        return $property->settings->time_zone ?? (string) config('app.timezone');
    }
}
