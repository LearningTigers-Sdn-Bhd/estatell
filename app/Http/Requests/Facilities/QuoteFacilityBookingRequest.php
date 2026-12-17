<?php

namespace App\Http\Requests\Facilities;

use App\Data\Facilities\FacilityBookingInputData;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Book facility Sheet's quote, for an event or a reservation. Times may be empty until staff pick them. `booking_id` is the booking being
 * edited. The `can:facilities.book` route middleware authorizes it.
 */
class QuoteFacilityBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->route('property');
        $propertyId = $property instanceof Property ? $property->id : null;

        return [
            'walk_in' => ['nullable', 'boolean', 'prohibits:event_id,reservation_id'],
            'event_id' => ['required_without_all:reservation_id,walk_in', 'prohibits:reservation_id', 'nullable', 'integer', Rule::exists('events', 'id')->where('property_id', $propertyId)],
            'reservation_id' => ['required_without_all:event_id,walk_in', 'nullable', 'integer', Rule::exists('reservations', 'id')->where('property_id', $propertyId)],
            'charge_to' => ['nullable', 'string', 'regex:/^[fu]\d+$/'],
            'facility_id' => ['required', 'integer', Rule::exists('facilities', 'id')->where('property_id', $propertyId)],
            'booking_id' => ['nullable', 'integer', Rule::exists('facility_bookings', 'id')->where('property_id', $propertyId)],
            'booking_date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i'],
            'quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'private' => ['nullable', 'boolean'],
            'unit_amount' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * A walk-in's non-room reservation, unsaved: Confirmed, on the booking's date only, as `BookWalkIn` makes it.
     */
    public function walkInEvent(Property $property): Event
    {
        $event = new Event([
            'starts_on' => $this->string('booking_date')->toString(),
            'ends_on' => $this->string('booking_date')->toString(),
            'status' => EventStatus::Confirmed,
        ]);
        $event->property_id = $property->id;

        return $event;
    }

    public function toInputData(): FacilityBookingInputData
    {
        return new FacilityBookingInputData(
            facilityId: $this->integer('facility_id'),
            bookingDate: $this->string('booking_date')->toString(),
            startsAt: $this->string('starts_at')->toString(),
            endsAt: $this->string('ends_at')->toString(),
            quantity: $this->integer('quantity'),
            unitAmount: $this->filled('unit_amount') ? $this->string('unit_amount')->toString() : null,
            notes: null,
            chargeTo: $this->filled('charge_to') ? $this->string('charge_to')->toString() : null,
            private: $this->boolean('private'),
        );
    }
}
