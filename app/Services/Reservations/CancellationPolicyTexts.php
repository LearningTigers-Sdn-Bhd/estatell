<?php

namespace App\Services\Reservations;

use App\Enums\Locale;
use App\Enums\SystemTransactionCode;
use App\Models\Property;
use App\Models\RoomRevenuePolicy;

/**
 * The Cancellation and No-show policy texts a guest document prints: the booking summary and the confirmation letter.
 */
class CancellationPolicyTexts
{
    /**
     * The texts in that order, empty ones left out. In Malay when asked for and that text is set, else in English.
     *
     * @return list<string>
     */
    public function for(Property $property, Locale $locale): array
    {
        $policies = RoomRevenuePolicy::query()
            ->where('property_id', $property->id)
            ->whereIn('code', [SystemTransactionCode::CancellationRevenue, SystemTransactionCode::NoShowRevenue])
            ->get()
            ->keyBy(fn (RoomRevenuePolicy $policy): string => $policy->code->value);
        $malay = $locale === Locale::Malay;
        $texts = [];

        foreach ([SystemTransactionCode::CancellationRevenue, SystemTransactionCode::NoShowRevenue] as $code) {
            $policy = $policies->get($code->value);

            if ($policy === null) {
                continue;
            }

            $text = trim($malay && filled(trim($policy->text_ms)) ? $policy->text_ms : $policy->text_en);

            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return $texts;
    }
}
