<?php

namespace App\Enums;

/**
 * Whether a facility is an activity (a tour or class guests join, with guides and boats) or a facility (something
 * to rent, like a hall or kayaks). Settings lists each kind on its own page. See docs/33-facilities/07-activities.md.
 */
enum FacilityKind: string
{
    case Activity = 'activity';
    case Facility = 'facility';

    public function label(): string
    {
        return match ($this) {
            self::Activity => __('Activity'),
            self::Facility => __('Facility'),
        };
    }

    /** The name prefix of the settings routes that list this kind, for example `settings.activities`. */
    public function settingsRouteName(): string
    {
        return match ($this) {
            self::Activity => 'settings.activities',
            self::Facility => 'settings.facilities',
        };
    }

    /**
     * The kind a facility gets when none is given, the same rule the backfill used: by person is an activity, by
     * item is a facility. Staff can move it afterwards.
     */
    public static function forBookedBy(FacilityBookedBy $bookedBy): self
    {
        return match ($bookedBy) {
            FacilityBookedBy::Person => self::Activity,
            FacilityBookedBy::Item => self::Facility,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()],
            self::cases(),
        );
    }
}
