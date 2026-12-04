import { expect, test } from 'vite-plus/test';
import {
    pickFields,
    pickStatus,
    pickerItems,
    picksFields,
} from './transport-picks';
import type { TransportPickOption } from './transport-picks';

const options: TransportPickOption[] = [
    { id: 1, name: 'Van 1', description: '10 seats', active: true },
    { id: 2, name: 'Van 2', active: true },
    { id: 3, name: 'Old van', active: false },
];

const rows = (
    query: string,
    picked = [] as { id: number | null; name: string }[],
    hidden?: (id: number) => boolean,
) =>
    pickerItems(query, options, picked, hidden).map((item) => [
        item.kind,
        item.label,
    ]);

test('lists the available rows that contain the typed text, and leaves out turned-off ones', () => {
    expect(rows('')).toEqual([
        ['option', 'Van 1'],
        ['option', 'Van 2'],
    ]);
    expect(rows('van 2')).toEqual([['option', 'Van 2']]);
});

test('offers Add for a name nobody has, ignoring case and outer spaces', () => {
    expect(rows('  Van rent Ali ')).toEqual([['add', 'Add "Van rent Ali"']]);
    expect(rows('VAN 1')).toEqual([['option', 'Van 1']]);
});

test('offers Turn on for the name of a turned-off row, with its stored name', () => {
    expect(rows('old VAN')).toEqual([['turn-on', 'Turn on "Old van"']]);
});

test('a picked row that is off stays listed, and a hidden row is listed only while picked', () => {
    expect(rows('', [{ id: 3, name: 'Old van' }])).toContainEqual([
        'option',
        'Old van (unavailable)',
    ]);
    expect(rows('', [], (id) => id === 2)).toEqual([['option', 'Van 1']]);
    expect(rows('van 2', [], (id) => id === 2)).toEqual([]);
    expect(
        rows('', [{ id: 2, name: 'Van 2' }], (id) => id === 2),
    ).toContainEqual(['option', 'Van 2']);
});

test('a picked new name is listed and not offered again', () => {
    expect(rows('jimmy', [{ id: null, name: 'Jimmy' }])).toEqual([
        ['option', 'Jimmy'],
    ]);
});

test('a pick says whether it is listed, new or turns a row back on', () => {
    expect(pickStatus({ id: 1, name: 'Van 1' }, options)).toBe('listed');
    expect(pickStatus({ id: null, name: 'Van rent Ali' }, options)).toBe('new');
    expect(pickStatus({ id: null, name: 'Old van' }, options)).toBe('turn-on');
});

test('a listed pick sends its id and a typed one its name', () => {
    expect(pickFields({ id: 1, name: 'Van 1' })).toEqual({ id: 1, name: null });
    expect(pickFields({ id: null, name: 'Jimmy' })).toEqual({
        id: null,
        name: 'Jimmy',
    });
    expect(pickFields(null)).toEqual({ id: null, name: null });
    expect(
        picksFields([
            { id: 1, name: 'Din' },
            { id: null, name: 'Jimmy' },
        ]),
    ).toEqual({ ids: [1], names: ['Jimmy'] });
});
