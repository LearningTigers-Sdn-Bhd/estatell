<?php

namespace App\Services\Registration;

use App\Enums\FieldVisibility;
use App\Enums\RegistrationCardFieldGroup;
use App\Models\Property;
use App\Models\RegistrationCard;
use App\Models\RegistrationCardFieldSetting;
use Illuminate\Support\Collection;

/**
 * The fields one card shows, in card order: the property's Layout, without the prices when the booking's source hides them.
 * The card page, the snapshot and the blank form all ask here, so they never disagree. It writes nothing.
 */
class RegistrationCardVisibleFields
{
    /**
     * @return Collection<int, RegistrationCardFieldSetting>
     */
    public function for(Property $property, RegistrationCard $card): Collection
    {
        $showsPrices = $this->showsPrices($card);

        return $property->registrationCardFields()->ordered()->get()
            ->filter(fn (RegistrationCardFieldSetting $setting): bool => $setting->visibility !== FieldVisibility::Hidden
                && ($showsPrices || $setting->field->group() !== RegistrationCardFieldGroup::Prices))
            ->values()
            ->toBase();
    }

    private function showsPrices(RegistrationCard $card): bool
    {
        $unit = $card->unitGuest()->firstOrFail()->reservationUnit()->with('reservation.bookingSource')->firstOrFail();

        return ! $unit->reservation->bookingSource->hides_card_prices;
    }
}
