<?php

namespace App\Http\Resources\Booking\V1;

use App\Enums\BookingSourceType;
use App\Enums\UnitStatus;
use App\Models\BookingSource;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A booking made on an OTA or by staff, as its guest sees it. A name can open it, so it never holds the guest's name, the
 * money or our booking code (which also opens the Concierge page). `reference` is the number the guest typed. The caller has
 * loaded `bookingSource.otaChannel` and `units.roomType`. See docs/29-booking-engine/02-api.md#view-only-bookings.
 *
 * @property Reservation $resource
 */
class ViewOnlyBookingResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(Reservation $reservation, private string $typedReference)
    {
        parent::__construct($reservation);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $units = $this->resource->units;
        $live = $units->reject(fn (ReservationUnit $unit): bool => $unit->status === UnitStatus::Cancelled);
        $dated = $live->isEmpty() ? $units : $live;

        return [
            'reference' => $this->typedReference,
            'status' => $this->resource->status->value,
            'arrival' => $dated->min('arrival_date')?->toDateString(),
            'departure' => $dated->max('departure_date')?->toDateString(),
            'rooms' => array_values($units->map(fn (ReservationUnit $unit): array => [
                'room_type' => $unit->roomType->name,
                'status' => $unit->status->value,
            ])->all()),
            'source' => [
                'type' => $this->resource->bookingSource->type->value,
                'name' => $this->sourceName($this->resource->bookingSource),
            ],
        ];
    }

    /**
     * Staff write the names of Direct sources for themselves, and a company's name is not the guest's to see, so only an OTA
     * sends its own name.
     */
    private function sourceName(BookingSource $source): ?string
    {
        return match ($source->type) {
            BookingSourceType::Ota => $source->otaChannel === null || $source->otaChannel->is_other ? $source->name : $source->otaChannel->name,
            BookingSourceType::Company => __('Travel agent'),
            default => null,
        };
    }
}
