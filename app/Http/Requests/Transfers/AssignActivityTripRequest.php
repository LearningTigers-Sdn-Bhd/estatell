<?php

namespace App\Http\Requests\Transfers;

use App\Data\Transfers\VanRunData;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Put an activity trip on a van, change it, or take it off (no vehicle and no driver): the session (`facility_id`,
 * `date`, `starts_at`, `ends_at`) and the same van, driver, guide and time picks as Put on a van. Whether the session is
 * a booked trip of the property is the Action's refusal. The route checks `transfers` and `reservations.manage`.
 */
class AssignActivityTripRequest extends FormRequest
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
        $phone = (new Phone)->country($this->property()->country_code ?? 'MY')->international();

        return [
            'facility_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'transfer_vehicle_id' => ['nullable', 'integer'],
            'transfer_driver_id' => ['nullable', 'integer'],
            'transfer_vehicle_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_vehicle_id'],
            'transfer_driver_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_driver_id'],
            'transfer_vehicle_registration' => ['nullable', 'string', 'max:30'],
            'transfer_vehicle_seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'transfer_driver_phone' => ['nullable', 'string', 'max:30', $phone],
            'transfer_guide_id' => ['nullable', 'integer'],
            'transfer_guide_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_guide_id'],
            'transfer_guide_phone' => ['nullable', 'string', 'max:30', $phone],
            'pickup_time' => ['nullable', 'date_format:H:i'],
        ];
    }

    public function tripDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('date'))->startOfDay();
    }

    /** Whether the trip comes off its van: no vehicle and no driver, picked or typed. */
    public function removes(): bool
    {
        $picks = $this->picks();

        return $picks->vehicleId === null && $picks->driverId === null && $picks->vehicleName === null && $picks->driverName === null;
    }

    public function picks(): VanRunData
    {
        $text = fn (string $key): ?string => filled($this->validated($key)) ? trim((string) $this->validated($key)) : null;
        $id = fn (string $key): ?int => filled($this->validated($key)) ? (int) $this->validated($key) : null;

        return new VanRunData(
            vehicleId: $id('transfer_vehicle_id'),
            driverId: $id('transfer_driver_id'),
            guideId: $id('transfer_guide_id'),
            pickupTime: $text('pickup_time'),
            vehicleName: $text('transfer_vehicle_name'),
            driverName: $text('transfer_driver_name'),
            guideName: $text('transfer_guide_name'),
            vehicleRegistration: $text('transfer_vehicle_registration'),
            vehicleSeats: $id('transfer_vehicle_seats'),
            driverPhone: $text('transfer_driver_phone'),
            guidePhone: $text('transfer_guide_phone'),
        );
    }

    private function property(): Property
    {
        /** @var Property $property */
        $property = $this->route('property');

        return $property;
    }
}
