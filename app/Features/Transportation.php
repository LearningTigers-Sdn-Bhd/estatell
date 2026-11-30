<?php

namespace App\Features;

use App\Enums\TransportMode;
use App\Models\Property;
use Laravel\Pennant\Attributes\Name;
use Laravel\Pennant\Feature;

/**
 * Unlocks the Transportation module. The stored value says which modes the property uses: a list such as
 * `["boat", "road"]` (Boats, Land transfers). See docs/24-transportation/07-transportation.md.
 */
#[Name('transportation')]
class Transportation
{
    /**
     * Off until a platform admin turns it on.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }

    /**
     * The modes the property may use. Empty while the feature is off.
     *
     * @return list<TransportMode>
     */
    public static function modes(Property $property): array
    {
        return self::fromValue(Feature::for($property)->value(self::class));
    }

    /**
     * The modes as their values, for the Settings › Transportation tabs.
     *
     * @return list<string>
     */
    public static function modeValues(Property $property): array
    {
        return array_map(fn (TransportMode $mode): string => $mode->value, self::modes($property));
    }

    /**
     * @return list<TransportMode>
     */
    public static function fromValue(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(TransportMode::cases(), fn (TransportMode $mode): bool => in_array($mode->value, $value, true)));
    }

    /**
     * Whether the feature is on and includes the mode.
     */
    public static function allows(Property $property, TransportMode $mode): bool
    {
        return in_array($mode, self::modes($property), true);
    }
}
