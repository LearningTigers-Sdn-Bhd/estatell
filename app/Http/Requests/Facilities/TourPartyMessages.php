<?php

namespace App\Http\Requests\Facilities;

/**
 * The messages for a tour's date and party, the same on the quote and on saving. The Book tour Sheet shows the quote's
 * under the fields while staff type.
 */
trait TourPartyMessages
{
    /**
     * @return array<string, string>
     */
    protected function partyMessages(): array
    {
        $adults = __('Enter 1 to 99 adults.');
        $age = __('Enter an age from 0 to 17.');

        return [
            'tour_date.required' => __('Pick a date.'),
            'adults.integer' => $adults,
            'adults.between' => $adults,
            'child_ages.*.integer' => $age,
            'child_ages.*.between' => $age,
        ];
    }
}
