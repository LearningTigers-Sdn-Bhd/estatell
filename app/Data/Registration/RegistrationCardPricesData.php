<?php

namespace App\Data\Registration;

use App\Models\RegistrationCard;
use App\Models\RegistrationCardFieldSetting;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/**
 * The Show prices switch of an unsigned card. Only the staff sheet gets the lines while prices are hidden, so the
 * preview can follow the switch. The guest screen never gets them.
 */
class RegistrationCardPricesData extends Data
{
    /**
     * @param  bool|null  $choice  What staff chose for this card, or null while it follows the booking's source
     * @param  list<array{field: string, label: string, value: string}>  $lines  The price fields the property's Layout shows. Empty when it shows none
     */
    public function __construct(
        public ?bool $choice,
        public bool $sourceShows,
        public array $lines,
    ) {}

    /**
     * @param  Collection<int, RegistrationCardFieldSetting>  $settings  the visible price fields, in card order
     * @param  array<string, string>  $stay  from `RegistrationCardStay`
     */
    public static function forCard(RegistrationCard $card, bool $sourceShows, Collection $settings, array $stay): self
    {
        return new self(
            choice: $card->show_prices,
            sourceShows: $sourceShows,
            lines: array_values($settings->map(fn (RegistrationCardFieldSetting $setting): array => [
                'field' => $setting->field->value,
                'label' => $setting->field->label(),
                'value' => $stay[$setting->field->value] ?? '',
            ])->all()),
        );
    }
}
