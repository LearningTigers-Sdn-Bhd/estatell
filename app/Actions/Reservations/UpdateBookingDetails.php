<?php

namespace App\Actions\Reservations;

use App\Enums\BookingSourceType;
use App\Enums\ReservationStatus;
use App\Models\BookingSource;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Channels\ChannelBookingLink;
use Illuminate\Support\Facades\DB;

class UpdateBookingDetails
{
    public function __construct(
        private UpdateReservationCompany $updateCompany,
        private UpdateReservationSalesPerson $updateSalesPerson,
        private UpdateReservationMarketSegment $updateMarketSegment,
        private ChannelBookingLink $channelBookingLink,
    ) {}

    /**
     * Save the booking source, external reference, company, sales person and market segment together: when one is refused,
     * nothing is saved or logged. Only the keys given are changed, and a value the reservation already has is not a change.
     * The company, sales person and market segment keep the rules of their own Actions.
     *
     * Refused when the source is locked (`booking_source_locked`: a Booking Engine or channel manager booking) or cannot be
     * picked (`booking_source_not_available`), when the reference of a channel manager booking changes
     * (`external_reference_locked`), when the company of a closed reservation changes (`company_locked`), or when a Company /
     * Travel agent source would have no company (`company_required`).
     * See docs/12-reservations/11-booking-sources.md#change-the-details-of-a-booking.
     *
     * @param  array{booking_source_id?: int, external_reference?: string|null, company_id?: int|null, sales_person_id?: int|null, market_segment_id?: int|null}  $changes
     */
    public function __invoke(User $actor, Reservation $reservation, array $changes, ?string $creditOverrideReason = null): ReservationResult
    {
        try {
            return DB::transaction(function () use ($actor, $reservation, $changes, $creditOverrideReason): ReservationResult {
                $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

                $this->checkCompany($locked, $changes);
                $this->saveSource($actor, $locked, $changes);
                $this->saveReference($actor, $locked, $changes);

                $company = array_key_exists('company_id', $changes) && $changes['company_id'] !== $locked->company_id
                    ? $this->accepted(($this->updateCompany)($actor, $locked, $changes['company_id'], $creditOverrideReason))
                    : null;

                if (array_key_exists('sales_person_id', $changes)) {
                    $this->accepted(($this->updateSalesPerson)($actor, $locked, $changes['sales_person_id']));
                }

                if (array_key_exists('market_segment_id', $changes)) {
                    $this->accepted(($this->updateMarketSegment)($actor, $locked, $changes['market_segment_id']));
                }

                $reservation->setRawAttributes($locked->getAttributes(), true);
                $reservation->unsetRelations();

                return ReservationResult::created($reservation, $company->unitsWithPostedRoomLines ?? [], $company->unitAdvances ?? []);
            });
        } catch (ReservationRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * An old booking that already breaks the source rule can still change its other fields.
     *
     * @param  array<string, int|string|null>  $changes
     */
    private function checkCompany(Reservation $locked, array $changes): void
    {
        $companyId = array_key_exists('company_id', $changes) ? $changes['company_id'] : $locked->company_id;
        $sourceId = $changes['booking_source_id'] ?? $locked->booking_source_id;
        $companyChanges = $companyId !== $locked->company_id;

        if ($companyChanges && in_array($locked->status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true)) {
            $this->refuse(ReservationResult::REFUSAL_COMPANY_LOCKED);
        }

        if ($companyId !== null || (! $companyChanges && $sourceId === $locked->booking_source_id)) {
            return;
        }

        $source = BookingSource::query()->withTrashed()->where('property_id', $locked->property_id)->find($sourceId);

        if ($source?->type->requiresCompany()) {
            $this->refuse(ReservationResult::REFUSAL_COMPANY_REQUIRED);
        }
    }

    /**
     * @param  array<string, int|string|null>  $changes
     */
    private function saveSource(User $actor, Reservation $locked, array $changes): void
    {
        $sourceId = $changes['booking_source_id'] ?? $locked->booking_source_id;

        if ($sourceId === $locked->booking_source_id) {
            return;
        }

        if ($locked->bookingSource->type->isBookingEngine() || $this->channelBookingLink->cameFromChannel($locked)) {
            $this->refuse(ReservationResult::REFUSAL_BOOKING_SOURCE_LOCKED);
        }

        $isAvailable = BookingSource::query()
            ->where('property_id', $locked->property_id)
            ->where('is_active', true)
            ->whereIn('type', [BookingSourceType::Direct, BookingSourceType::Ota, BookingSourceType::Company])
            ->whereKey($sourceId)
            ->exists();

        if (! $isAvailable) {
            $this->refuse(ReservationResult::REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE);
        }

        $this->save($actor, $locked, 'booking_source_id', $sourceId, 'reservation.booking_source_updated', 'Reservation booking source updated');
        $locked->unsetRelation('bookingSource');
    }

    /**
     * @param  array<string, int|string|null>  $changes
     */
    private function saveReference(User $actor, Reservation $locked, array $changes): void
    {
        if (! array_key_exists('external_reference', $changes)) {
            return;
        }

        $reference = trim((string) $changes['external_reference']);
        $reference = $reference === '' ? null : $reference;

        if ($reference === $locked->external_reference) {
            return;
        }

        if ($this->channelBookingLink->cameFromChannel($locked)) {
            $this->refuse(ReservationResult::REFUSAL_EXTERNAL_REFERENCE_LOCKED);
        }

        $this->save($actor, $locked, 'external_reference', $reference, 'reservation.external_reference_updated', 'Reservation external reference updated');
    }

    private function save(User $actor, Reservation $locked, string $field, int|string|null $value, string $event, string $description): void
    {
        $old = $locked->getAttribute($field);
        $locked->forceFill([$field => $value])->save();

        activity()
            ->performedOn($locked)
            ->causedBy($actor)
            ->event($event)
            ->withProperties([
                'property_id' => $locked->property_id,
                'old' => [$field => $old],
                'new' => [$field => $value],
            ])
            ->log($description);
    }

    private function accepted(ReservationResult $result): ReservationResult
    {
        if ($result->isRefused()) {
            throw new ReservationRefused($result);
        }

        return $result;
    }

    private function refuse(string $refusal): never
    {
        throw new ReservationRefused(ReservationResult::refused($refusal));
    }
}
