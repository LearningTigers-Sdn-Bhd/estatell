<?php

namespace App\Actions\AiAssistant;

use App\Models\Property;
use App\Models\PropertyAgeGroup;

/**
 * Sets the two hotel changes a test case may ask for on the AI test hotel: a Teen 12 to 17 age group and Max rooms in
 * one chat quote. It does not lock the hotel, so cases can run side by side. Call it inside `HideTestHotel::reveal`.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#test-hotel.
 */
class SetAiTestHotelChanges
{
    public function __invoke(Property $hotel, bool $teenAgeGroup, ?int $maxQuoteRooms): void
    {
        $hotel->settings->forceFill(['ai_max_quote_rooms' => $maxQuoteRooms ?? 4])->save();

        $teen = PropertyAgeGroup::query()->where('property_id', $hotel->id)->where('label', 'Teen');

        if (! $teenAgeGroup) {
            $teen->delete();
        } elseif (! $teen->exists()) {
            PropertyAgeGroup::query()->forceCreate(['property_id' => $hotel->id, 'label' => 'Teen', 'min_age' => 12, 'max_age' => 17]);
        }
    }
}
