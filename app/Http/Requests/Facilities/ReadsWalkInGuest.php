<?php

namespace App\Http\Requests\Facilities;

use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * The walk-in's name and phone (`guest.full_name`, `guest.phone`), shared by the walk-in booking and walk-in tour
 * requests. See docs/33-facilities/04-facility-bookings.md#walk-in.
 */
trait ReadsWalkInGuest
{
    /**
     * The walk-in's name and phone, the phone in E.164, as `BookWalkIn` and `BookWalkInTour` take them.
     *
     * @return array<string, mixed>
     */
    public function guestProfile(): array
    {
        /** @var array<string, mixed> $guest */
        $guest = $this->validated('guest');

        return GuestProfileRules::attributes(Arr::only($guest, ['full_name', 'phone']), $this->phoneRegion());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function guestRules(): array
    {
        return [
            'guest' => ['required', 'array'],
            'guest.full_name' => ['required', 'string', 'max:150'],
            'guest.phone' => GuestProfileRules::for($this->phoneRegion())['phone'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function guestMessages(): array
    {
        return ['guest.full_name.required' => __('Enter the guest\'s name.')];
    }

    private function phoneRegion(): string
    {
        $property = $this->route('property');

        return $property instanceof Property ? ($property->country_code ?? 'MY') : 'MY';
    }
}
