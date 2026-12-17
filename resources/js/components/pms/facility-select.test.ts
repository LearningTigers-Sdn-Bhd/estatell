import { expect, test } from 'vite-plus/test';
import { facilityGroups } from './facility-select';

test('options sit under their group heading, in the order the groups first appear', () => {
    expect(
        facilityGroups([
            { value: '1', label: 'Night Walk', group: 'Activities' },
            { value: '2', label: 'Hall', group: 'Facilities' },
            { value: '3', label: 'River Cruise', group: 'Activities' },
        ]),
    ).toEqual([
        {
            value: 'Activities',
            items: [
                { value: '1', label: 'Night Walk', group: 'Activities' },
                { value: '3', label: 'River Cruise', group: 'Activities' },
            ],
        },
        {
            value: 'Facilities',
            items: [{ value: '2', label: 'Hall', group: 'Facilities' }],
        },
    ]);
});
