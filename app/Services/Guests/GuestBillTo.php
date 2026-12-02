<?php

namespace App\Services\Guests;

use App\Models\Guest;

/**
 * The address lines of a guest who pays, for the Bill to cell of a printed document: line 1, line 2, "postcode city",
 * state, then the country only with a street, postcode or city. Empty lines are left out. It reads nothing else.
 */
class GuestBillTo
{
    public function __construct(private CountryOptions $countryOptions) {}

    /**
     * @return list<string>
     */
    public function addressLines(Guest $guest): array
    {
        $address = array_values(array_filter([
            $guest->address_line1,
            $guest->address_line2,
            trim(($guest->postal_code ?? '').' '.($guest->city ?? '')),
            $guest->state,
        ], filled(...)));

        return array_values(array_filter([
            ...$address,
            $address === [] ? null : $this->countryOptions->name($guest->country_code),
        ], filled(...)));
    }
}
