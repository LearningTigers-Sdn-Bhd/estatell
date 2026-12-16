<?php

namespace App\Http\Requests\Reservations;

use App\Data\Packages\AddTripStayData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add stay to trip: the lodge, its plan and room type, and the stay's dates. `AddTripStay` checks the lodge, the plan
 * and the dates against the trip.
 */
class AddTripStayRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'property_id' => ['required', 'integer'],
            'rate_plan_id' => ['required', 'integer'],
            'room_type_id' => ['required', 'integer'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
        ];
    }

    public function toData(): AddTripStayData
    {
        return new AddTripStayData(
            propertyId: $this->integer('property_id'),
            ratePlanId: $this->integer('rate_plan_id'),
            roomTypeId: $this->integer('room_type_id'),
            arrivalDate: $this->date('arrival_date', 'Y-m-d')->toImmutable(),
            departureDate: $this->date('departure_date', 'Y-m-d')->toImmutable(),
        );
    }
}
