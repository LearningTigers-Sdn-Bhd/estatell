<?php

namespace App\Services\ExtraBeds;

use App\Actions\ExtraBeds\UnitExtraBedResult;
use Carbon\CarbonImmutable;

/**
 * Turns the refusal of an extra bed Action into a message and the form field it belongs to.
 */
class ExtraBedRefusals
{
    /**
     * @return array<string, string>
     */
    public function errors(UnitExtraBedResult $result): array
    {
        $field = match ($result->refusal) {
            UnitExtraBedResult::REFUSAL_NOT_FOUND, UnitExtraBedResult::REFUSAL_FULL => 'extra_bed_id',
            UnitExtraBedResult::REFUSAL_DATES_INVALID, UnitExtraBedResult::REFUSAL_NIGHTS_CHARGED => 'ends_on',
            UnitExtraBedResult::REFUSAL_DATES_IN_PAST, UnitExtraBedResult::REFUSAL_STARTED => 'starts_on',
            UnitExtraBedResult::REFUSAL_AMOUNT_INVALID => 'unit_amount',
            UnitExtraBedResult::REFUSAL_GUEST_NOT_IN_UNIT, UnitExtraBedResult::REFUSAL_PARTY => 'sleeper',
            default => 'form',
        };

        return [$field => $this->message($result)];
    }

    public function message(UnitExtraBedResult $result): string
    {
        return match ($result->refusal) {
            UnitExtraBedResult::REFUSAL_NOT_FOUND => __('This extra bed is not available any more.'),
            UnitExtraBedResult::REFUSAL_FULL => __('None is free on the night of :date.', ['date' => CarbonImmutable::parse((string) $result->detail)->format('d M Y')]),
            UnitExtraBedResult::REFUSAL_DATES_INVALID => __('The nights must be within the stay, and end after they start.'),
            UnitExtraBedResult::REFUSAL_DATES_IN_PAST => __('The nights cannot be before today.'),
            UnitExtraBedResult::REFUSAL_STARTED => __('This bed is already in the room, so its first night cannot change.'),
            UnitExtraBedResult::REFUSAL_NIGHTS_CHARGED => __('Its nights are already charged. Reverse the charge on the folio first.'),
            UnitExtraBedResult::REFUSAL_AMOUNT_INVALID => __('Enter an amount such as 50.00, or 0 for free.'),
            UnitExtraBedResult::REFUSAL_GUEST_NOT_IN_UNIT => __('This guest is not in this room.'),
            UnitExtraBedResult::REFUSAL_GUESTS_NEED_BED => __('The room has more guests than its type takes. Change the guests first, then remove the bed.'),
            UnitExtraBedResult::REFUSAL_NOT_FOR_UNIT => __('Extra beds are for overnight rooms only.'),
            UnitExtraBedResult::REFUSAL_PARTY => (string) $result->detail,
            default => __('This unit is closed, so it cannot change.'),
        };
    }
}
