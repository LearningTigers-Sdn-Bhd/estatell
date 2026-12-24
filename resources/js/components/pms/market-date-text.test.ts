import { expect, test } from 'vite-plus/test';
import { dayText, dayTile, monthHeading, statesText } from './market-date-text';

test('a date reads as a tile, a month and a weekday or range', () => {
    expect(dayTile('2026-12-05')).toEqual({ day: '5', month: 'Dec' });
    expect(monthHeading('2026-12-05')).toBe('December 2026');
    expect(dayText({ startsOn: '2026-12-25', endsOn: '2026-12-25' })).toBe(
        'Friday',
    );
    expect(dayText({ startsOn: '2026-12-05', endsOn: '2026-12-31' })).toBe(
        'Sat 5 Dec to Thu 31 Dec, 27 days',
    );
});

test('states name the shorter side', () => {
    const all = ['Johor', 'Kedah', 'Perak', 'Sabah'];

    expect(statesText([], all)).toBe('Everywhere');
    expect(statesText(['Sabah'], all)).toBe('Sabah');
    expect(statesText(['Johor', 'Kedah'], all)).toBe('Johor, Kedah');
    expect(statesText(['Johor', 'Perak', 'Sabah'], all)).toBe(
        'All states except Kedah',
    );
});
