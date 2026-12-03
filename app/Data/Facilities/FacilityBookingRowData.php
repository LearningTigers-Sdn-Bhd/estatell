<?php

namespace App\Data\Facilities;

use App\Data\Shared\BadgeData;
use App\Enums\FacilityBookingStatus;
use App\Models\FacilityBooking;
use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;

/**
 * One row of an event's Bookings tab, and what the Book facility Sheet needs to edit it. Times are `HH:MM`. `amount`
 * is the price before tax (the unit price times the rate basis quantity), or null when charged by hand or in the package
 * (`includedInPackage`). The `can*`
 * flags already combine the status and the user's `facilities.book`. A reservation's booking also names its folio:
 * `chargeTo` is its Charge to value (`f{folio id}`) and `chargeToLabel` the folio's name with its payer. An event's
 * booking has neither (always the event folio). `posted` is true once its charge is on the folio; a posted booking
 * cannot be edited (cancel it and book again), and cancelling reverses the charge. `canPostNow` (Post now) needs a
 * Confirmed booking with a price that is not posted, and `folio.post-charge`. `children` is how many of `quantity` are
 * children (0 on an Item booking).
 */
class FacilityBookingRowData extends Data
{
    public function __construct(
        public int $id,
        public int $facilityId,
        public string $facilityName,
        public string $bookingDate,
        public string $startsAt,
        public string $endsAt,
        public int $quantity,
        public string $capacityUnitLabel,
        public ?string $unitAmount,
        public ?string $amount,
        public string $rateBasisLabel,
        public ?string $notes,
        public BadgeData $status,
        public bool $canEdit,
        public bool $canCancel,
        public bool $posted = false,
        public bool $canPostNow = false,
        public ?string $chargeTo = null,
        public ?string $chargeToLabel = null,
        public bool $private = false,
        public int $children = 0,
        public bool $includedInPackage = false,
        public ?string $tourName = null,
    ) {}

    /**
     * Expects `facility` to be loaded. A tour (a day package) shows its tour name, is charged once at its price, and is
     * not edited (cancel and book again). `$canChange` is false when the user lacks `facilities.book` or the owner takes
     * no bookings. `$canPost` is the user's `folio.post-charge`.
     */
    public static function fromModel(FacilityBooking $booking, bool $canChange, ?string $chargeToLabel = null, bool $posted = false, bool $canPost = false): self
    {
        $facility = $booking->facility;
        $live = $booking->status !== FacilityBookingStatus::Cancelled;
        $isTour = $booking->tour_rate_plan_id !== null;
        $units = $isTour ? 1 : $facility->rate_basis->quantity($booking->starts_at, $booking->ends_at, $booking->quantity, $facility->booked_by, $booking->private);

        return new self(
            id: $booking->id,
            facilityId: $facility->id,
            facilityName: $facility->name,
            bookingDate: $booking->booking_date->toDateString(),
            startsAt: substr($booking->starts_at, 0, 5),
            endsAt: substr($booking->ends_at, 0, 5),
            quantity: $booking->quantity,
            capacityUnitLabel: $facility->booked_by->unit($booking->quantity),
            unitAmount: $booking->unit_amount,
            amount: $booking->unit_amount === null ? null : (string) BigDecimal::of($booking->unit_amount)->multipliedBy($units)->toScale(2),
            rateBasisLabel: match (true) {
                $isTour => __('Tour'),
                $booking->private => __('Private'),
                default => $facility->rate_basis->label($facility->booked_by),
            },
            notes: $booking->notes,
            status: BadgeData::fromFacilityBookingStatus($booking->status),
            canEdit: $canChange && $live && ! $posted && ! $isTour,
            canCancel: $canChange && $live,
            posted: $posted,
            canPostNow: $canChange && $canPost && ! $posted && $booking->status === FacilityBookingStatus::Confirmed && $booking->unit_amount !== null,
            chargeTo: $booking->reservation_id === null ? null : 'f'.$booking->folio_id,
            chargeToLabel: $chargeToLabel,
            private: $booking->private,
            children: $booking->children,
            includedInPackage: $booking->included_in_package,
            tourName: ! $isTour ? null : ($booking->relationLoaded('tourRatePlan') ? $booking->tourRatePlan->name : $booking->tourRatePlan()->value('name')),
        );
    }
}
