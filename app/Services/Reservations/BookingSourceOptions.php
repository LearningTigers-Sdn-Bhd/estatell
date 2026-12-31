<?php

namespace App\Services\Reservations;

use App\Data\Reservations\BookingSourceOptionData;
use App\Enums\BookingSourceType;
use App\Enums\CompanyStatus;
use App\Enums\ReservationStatus;
use App\Models\BookingSource;
use App\Models\Company;
use App\Models\Property;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The booking sources the booking form and the reservations list filter offer, grouped by type: Direct, OTA, Company,
 * Walk-in. See docs/12-reservations/11-booking-sources.md.
 */
class BookingSourceOptions
{
    /**
     * The sources the booking form offers. Walk-in mode offers only the Walk-in source. The other forms offer the
     * active Direct, OTA and Walk-in sources for any date, and Company / Travel agent when the staff member may use
     * companies and the property has an Active company.
     *
     * @return list<BookingSourceOptionData>
     */
    public function forBooking(Property $property, bool $walkIn, bool $canUseCompany): array
    {
        $types = $walkIn
            ? [BookingSourceType::WalkIn]
            : [BookingSourceType::Direct, BookingSourceType::Ota, BookingSourceType::WalkIn, ...($canUseCompany ? [BookingSourceType::Company] : [])];

        return $this->data($this->sources($property)->filter(
            fn (BookingSource $source): bool => $source->is_active && in_array($source->type, $types, true),
        ));
    }

    /**
     * The sources a saved booking can change to, with its own one kept whatever its type or state. Company / Travel agent
     * is offered only when the booking has a company or can still get one.
     *
     * @return list<BookingSourceOptionData>
     */
    public function forReservation(Reservation $reservation, bool $canViewCompany): array
    {
        $isClosed = in_array($reservation->status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true);
        $canHaveCompany = $reservation->company_id !== null
            || (! $isClosed && Company::query()->where('property_id', $reservation->property_id)->where('status', CompanyStatus::Active)->exists());
        $types = [BookingSourceType::Direct, BookingSourceType::Ota, BookingSourceType::WalkIn, ...($canViewCompany && $canHaveCompany ? [BookingSourceType::Company] : [])];

        return $this->data($this->sources($reservation->property, withDeletedInUse: true, ticked: [$reservation->booking_source_id])->filter(
            fn (BookingSource $source): bool => $source->id === $reservation->booking_source_id
                || (! $source->trashed() && $source->is_active && in_array($source->type, $types, true)),
        ));
    }

    /**
     * Every source of the property for the list filter. Inactive sources stay, and so do deleted sources that a booking
     * uses, because old bookings have them. The ticked sources are always listed, so staff can untick a deleted one.
     *
     * @param  list<int>  $ticked
     * @return list<BookingSourceOptionData>
     */
    public function forFilter(Property $property, array $ticked = []): array
    {
        return $this->data($this->sources($property, withDeletedInUse: true, ticked: $ticked));
    }

    /**
     * @param  list<int>  $ticked
     * @return Collection<int, BookingSource>
     */
    private function sources(Property $property, bool $withDeletedInUse = false, array $ticked = []): Collection
    {
        return BookingSource::query()
            ->where('property_id', $property->id)
            ->when($withDeletedInUse, fn (Builder $query) => $query->withTrashed()->where(
                fn (Builder $query) => $query->whereNull('deleted_at')->orWhereHas('reservations')->orWhereIn('id', $ticked),
            ))
            ->ordered()
            ->get()
            ->sortBy([
                fn (BookingSource $a, BookingSource $b): int => $a->type->listOrder() <=> $b->type->listOrder(),
                fn (BookingSource $a, BookingSource $b): int => (int) ! $a->is_active <=> (int) ! $b->is_active,
            ])
            ->values();
    }

    /**
     * @param  Collection<int, BookingSource>  $sources
     * @return list<BookingSourceOptionData>
     */
    private function data(Collection $sources): array
    {
        return array_values($sources->map(BookingSourceOptionData::fromModel(...))->all());
    }
}
