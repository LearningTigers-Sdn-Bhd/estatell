import { expect, test } from 'vite-plus/test';
import { facilityPickerOptions } from './facility-picker-options';

const option = (
    id: number,
    name: string,
    kind: App.Enums.FacilityKind,
): App.Data.Facilities.FacilityOptionData =>
    ({
        id,
        name,
        kind,
        capacityLabel: '',
    }) as App.Data.Facilities.FacilityOptionData;

test('activities come first, then facilities, each in settings order', () => {
    const options = facilityPickerOptions([
        option(1, 'BBQ pit', 'facility'),
        option(2, 'River Safari', 'activity'),
        option(3, 'Meeting Room', 'facility'),
        option(4, 'Night Walk', 'activity'),
    ]);

    expect(options.map((one) => [one.group, one.label])).toEqual([
        ['Activities', 'River Safari'],
        ['Activities', 'Night Walk'],
        ['Facilities', 'BBQ pit'],
        ['Facilities', 'Meeting Room'],
    ]);
});

test('a kind with no options has no group', () => {
    const options = facilityPickerOptions([option(1, 'BBQ pit', 'facility')]);

    expect(options.map((one) => one.group)).toEqual(['Facilities']);
});
