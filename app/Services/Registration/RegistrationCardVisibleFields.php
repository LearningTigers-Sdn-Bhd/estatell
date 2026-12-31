<?php

namespace App\Services\Registration;

use App\Enums\FieldVisibility;
use App\Enums\RegistrationCardFieldGroup;
use App\Models\Property;
use App\Models\RegistrationCard;
use App\Models\RegistrationCardFieldSetting;
use Illuminate\Support\Collection;

/**
 * The fields one card shows, in card order: the property's Layout, without the prices when this card hides them. Staff
 * choose that for one card; until they do, the booking's source decides.
 * The card page, the snapshot and the blank form all ask here, so they never disagree. It writes nothing.
 */
class RegistrationCardVisibleFields
{
    /**
     * @return Collection<int, RegistrationCardFieldSetting>
     */
    public function for(Property $property, RegistrationCard $card): Collection
    {
        $visible = $this->inLayout($property);

        return $card->show_prices ?? $this->sourceShowsPrices($card)
            ? $visible
            : $visible->reject($this->isPrice(...))->values();
    }

    /**
     * The price fields the property's Layout shows, whatever this card or its source says.
     *
     * @return Collection<int, RegistrationCardFieldSetting>
     */
    public function pricesInLayout(Property $property): Collection
    {
        return $this->inLayout($property)->filter($this->isPrice(...))->values();
    }

    public function sourceShowsPrices(RegistrationCard $card): bool
    {
        $unit = $card->unitGuest()->firstOrFail()->reservationUnit()->with('reservation.bookingSource')->firstOrFail();

        return ! $unit->reservation->bookingSource->hides_card_prices;
    }

    /**
     * @return Collection<int, RegistrationCardFieldSetting>
     */
    private function inLayout(Property $property): Collection
    {
        return $property->registrationCardFields()->ordered()->get()
            ->filter(fn (RegistrationCardFieldSetting $setting): bool => $setting->visibility !== FieldVisibility::Hidden)
            ->values()
            ->toBase();
    }

    private function isPrice(RegistrationCardFieldSetting $setting): bool
    {
        return $setting->field->group() === RegistrationCardFieldGroup::Prices;
    }
}
