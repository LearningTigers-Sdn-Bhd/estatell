<?php

namespace App\Http\Requests\Admin;

use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A Channel Manager only price: the platform default, or the property in the route's. Any part may be zero.
 */
class StoreChannelManagerPriceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        return [
            'monthly_fee' => ['required', 'decimal:0,2', 'min:0', 'max:99999'],
            'included_rooms' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'extra_room_fee' => ['required', 'decimal:0,2', 'min:0', 'max:9999'],
            'booking_percent' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'effective_from' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
                Rule::unique('channel_manager_prices', 'effective_from')->where(fn ($query) => $property instanceof Property
                    ? $query->where('property_id', $property->id)
                    : $query->whereNull('property_id')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'effective_from.after_or_equal' => __('Choose today or a later date.'),
            'effective_from.unique' => __('There is already a price from that date.'),
        ];
    }

    /**
     * @return array{monthly_fee: string, included_rooms: int|null, extra_room_fee: string, booking_percent: string}
     */
    public function price(): array
    {
        $includedRooms = $this->validated('included_rooms');

        return [
            'monthly_fee' => (string) $this->validated('monthly_fee'),
            'included_rooms' => $includedRooms === null ? null : (int) $includedRooms,
            'extra_room_fee' => (string) $this->validated('extra_room_fee'),
            'booking_percent' => (string) $this->validated('booking_percent'),
        ];
    }

    public function effectiveFrom(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->validated('effective_from'));
    }
}
