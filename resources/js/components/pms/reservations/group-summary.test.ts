import { expect, test } from 'vite-plus/test';
import { groupSummary } from './group-summary';

test('a group of reservations shows how many', () => {
    expect(groupSummary({ reservations: 1, rooms: null })).toBe(
        '1 reservation',
    );
    expect(groupSummary({ reservations: 14, rooms: null })).toBe(
        '14 reservations',
    );
});

test('a group of rooms shows rooms, beds and guests, without zeros', () => {
    const summary = (
        rooms: number,
        beds: number,
        adults: number,
        children: number,
    ) =>
        groupSummary({
            reservations: null,
            rooms: { rooms, beds, adults, children },
        });

    expect(summary(12, 0, 20, 4)).toBe('12 rooms · 20 adults · 4 children');
    expect(summary(1, 0, 1, 1)).toBe('1 room · 1 adult · 1 child');
    expect(summary(0, 4, 4, 0)).toBe('4 beds · 4 adults');
    expect(summary(2, 1, 5, 0)).toBe('2 rooms · 1 bed · 5 adults');
    expect(summary(0, 0, 0, 0)).toBe('0 rooms');
});
