<?php

namespace App\Data\UnitOwners;

use App\Models\Property;
use Spatie\LaravelData\Data;

/**
 * One property in the owner portal's property switcher.
 */
class OwnerSwitcherData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $logoUrl,
    ) {}

    public static function fromProperty(Property $property): self
    {
        return new self(
            code: $property->code,
            name: $property->name,
            logoUrl: self::logoUrl($property),
        );
    }

    public static function logoUrl(Property $property): ?string
    {
        $logo = $property->getFirstMedia(Property::LOGO);

        return $logo === null ? null : route('owner.logo', ['property' => $property->code, 'v' => $logo->id], absolute: false);
    }
}
