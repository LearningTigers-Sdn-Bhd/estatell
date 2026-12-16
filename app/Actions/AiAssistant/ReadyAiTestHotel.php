<?php

namespace App\Actions\AiAssistant;

use App\Models\AiTestRun;
use App\Models\Property;
use App\Models\Scopes\HideTestHotel;

/**
 * The AI test hotel with today's dates, for a test chat or a test run. While a run is active the hotel is used as it
 * is: a refresh locks its row, so it would wait for the running cases and hold up the next ones. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#test-hotel.
 */
class ReadyAiTestHotel
{
    public function __construct(private readonly BuildAiTestHotel $buildHotel) {}

    public function __invoke(): Property
    {
        $hotel = AiTestRun::query()->active()->exists() ? self::find() : null;

        return $hotel ?? ($this->buildHotel)(now(BuildAiTestHotel::TIME_ZONE)->startOfDay())->property;
    }

    /**
     * The hotel as it is, or null before its first build.
     */
    public static function find(): ?Property
    {
        return HideTestHotel::reveal(fn (): ?Property => Property::query()->where('is_test_hotel', true)->with('settings')->first());
    }
}
