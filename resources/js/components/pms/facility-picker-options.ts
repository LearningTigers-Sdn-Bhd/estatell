import type { EnumOption } from '@/components/pms/enum-select';

type Facility = App.Data.Facilities.FacilityOptionData;

const GROUPS: { kind: App.Enums.FacilityKind; label: string }[] = [
    { kind: 'activity', label: 'Activities' },
    { kind: 'facility', label: 'Facilities' },
];

/**
 * The options of an Activity or facility select: Activities first, then Facilities, each in settings order. A group
 * with no options is left out. The Book Sheet and the New event lines use it.
 * See docs/33-facilities/07-activities.md#book-sheet.
 */
export function facilityPickerOptions(facilities: Facility[]): EnumOption[] {
    return GROUPS.flatMap(({ kind, label }) =>
        facilities
            .filter((facility) => facility.kind === kind)
            .map((facility) => ({
                value: String(facility.id),
                label: facility.name,
                description: facility.capacityLabel,
                group: label,
            })),
    );
}
