<?php

namespace App\Data\Events;

use App\Data\Guests\GuestOptionData;
use App\Data\Shared\BadgeData;
use App\Enums\EventStatus;
use App\Models\Event;
use Spatie\LaravelData\Data;

/**
 * The event page header, its summary and the Edit event form. The `can*` flags already combine the status and the
 * user's `events.manage`. `tripReference` is the lead booking of the trip this event is a day trip of, linked when the user can open it.
 */
class EventData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $name,
        public string $payerName,
        public ?string $payerPhone,
        public ?GuestOptionData $payerGuest,
        public ?int $payerCompanyId,
        public string $startsOn,
        public string $endsOn,
        public ?string $notes,
        public BadgeData $status,
        public bool $canEdit,
        public bool $canConfirm,
        public bool $canCancel,
        public ?string $tripReference = null,
        public ?string $tripHref = null,
    ) {}

    /**
     * Expects `payerGuest`, `payerCompany` and `trip` with its lead reservation and property to be loaded. `$canOpenTrip`: the user may open the trip lodge.
     */
    public static function fromModel(Event $event, bool $canManage, bool $canOpenTrip = false): self
    {
        $live = in_array($event->status, [EventStatus::Tentative, EventStatus::Confirmed], true);

        return new self(
            id: $event->id,
            number: $event->number,
            name: $event->name,
            payerName: $event->payerGuest->full_name ?? $event->payerCompany->name ?? '',
            payerPhone: $event->payerGuest->phone ?? $event->payerCompany?->contact_phone,
            payerGuest: $event->payerGuest === null ? null : GuestOptionData::fromModel($event->payerGuest),
            payerCompanyId: $event->payer_company_id,
            startsOn: $event->starts_on->toDateString(),
            endsOn: $event->ends_on->toDateString(),
            notes: $event->notes,
            status: BadgeData::fromEventStatus($event->status),
            canEdit: $canManage && $live,
            canConfirm: $canManage && $event->status->canTransitionTo(EventStatus::Confirmed) && $event->status === EventStatus::Tentative,
            canCancel: $canManage && $event->status->canTransitionTo(EventStatus::Cancelled),
            tripReference: $event->trip?->leadReservation->reference,
            tripHref: $event->trip !== null && $canOpenTrip ? route('reservations.show', ['property' => $event->trip->property->code, 'reservation' => $event->trip->lead_reservation_id]) : null,
        );
    }
}
