<?php

use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;

/** @return array{0: User, 1: Property} */
function printingProperty(): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    $property->update([
        'address_line1' => 'Lot 12, Jalan Pantai',
        'postal_code' => '88000',
        'city' => 'Kota Kinabalu',
        'country_code' => 'MY',
        'contact_phone' => '+60 88 123 456',
        'contact_email' => 'stay@example.com',
        'registration_number' => '202301012345',
        'tin' => 'C1234567890',
    ]);
    PropertySetting::factory()->for($property)->create();

    return [$owner, $property->refresh()];
}

function printSettingsUrl(Property $property, string $path = ''): string
{
    return '/p/'.$property->code.'/settings/'.$path;
}
