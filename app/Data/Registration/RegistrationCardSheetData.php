<?php

namespace App\Data\Registration;

use App\Data\Property\PrintLookData;
use App\Enums\IdentityDocumentType;
use App\Enums\Locale;
use App\Enums\RegistrationCardHeader;
use App\Models\Property;
use App\Services\Guests\CountryOptions;
use Spatie\LaravelData\Data;

/**
 * The staff registration card preview sheet of one guest. `card` is null when there is none to show, and `problem`
 * says why. See docs/16-registration/04-signing-flow.md#staff-card-sheet.
 */
class RegistrationCardSheetData extends Data
{
    /**
     * @param  list<array{value: string, label: string}>  $identityTypes
     * @param  list<array{value: string, label: string}>  $countries
     * @param  list<RegistrationCardGuestData>  $guests  The guests of the reservation staff can switch to
     */
    public function __construct(
        public ?RegistrationCardPageData $card,
        public ?RegistrationCardPricesData $prices,
        public ?string $problem,
        public string $propertyName,
        public ?PrintLookData $look,
        public RegistrationCardHeader $header,
        public array $identityTypes,
        public array $countries,
        public array $guests,
    ) {}

    /**
     * @param  list<RegistrationCardGuestData>  $guests
     */
    public static function forCard(Property $property, RegistrationCardPageData $card, ?RegistrationCardPricesData $prices, CountryOptions $countries, array $guests): self
    {
        return new self(
            card: $card,
            prices: $prices,
            problem: null,
            propertyName: $property->name,
            look: PrintLookData::forProperty($property, withLogo: true),
            header: $property->settings->registration_card_header ?? RegistrationCardHeader::Compact,
            identityTypes: IdentityDocumentType::options(),
            countries: $countries->options(Locale::English->value),
            guests: $guests,
        );
    }

    public static function withProblem(Property $property, string $problem): self
    {
        return new self(card: null, prices: null, problem: $problem, propertyName: $property->name, look: null, header: RegistrationCardHeader::Compact, identityTypes: [], countries: [], guests: []);
    }
}
