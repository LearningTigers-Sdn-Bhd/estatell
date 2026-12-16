import { expect, test } from 'vite-plus/test';
import { groupCases } from './ai-test-case-groups';

const row = (id: number, name: string, group: string) => ({
    id,
    name,
    group,
    place: 'Lobby',
});
const cases = [
    row(1, 'Breakfast', 'Facts'),
    row(2, 'Baby', 'Children'),
    row(3, 'Parking', 'Facts'),
];

test('groups follow their first case and keep the case order', () => {
    expect(
        groupCases(cases, '').map((group) => [
            group.name,
            group.shown.map((shown) => shown.id),
        ]),
    ).toEqual([
        ['Facts', [1, 3]],
        ['Children', [2]],
    ]);
});

test('a search hides groups with no match and keeps the whole group for moves', () => {
    const [facts, ...others] = groupCases(cases, ' PARK ');

    expect(others).toEqual([]);
    expect(facts.shown.map((shown) => shown.id)).toEqual([3]);
    expect(facts.all).toHaveLength(2);
});
