import { expect, test } from 'vite-plus/test';
import {
    canSaveDates,
    dayPresets,
    pickedDay,
    pickedStay,
    stayPresets,
} from './quick-dates';

const fromToday = { dateOffsetDays: 0, dateSpanDays: null };

test('the quick dates count from the business date', () => {
    expect(stayPresets('2026-12-08')).toEqual([
        { label: 'From today', from: '2026-12-08', to: '' },
        { label: 'Today', from: '2026-12-08', to: '2026-12-08' },
        { label: 'Tomorrow', from: '2026-12-09', to: '2026-12-09' },
        { label: 'Next 7 days', from: '2026-12-08', to: '2026-12-14' },
        { label: 'Next 30 days', from: '2026-12-08', to: '2027-01-06' },
        { label: 'All dates', from: '', to: '' },
    ]);
    expect(dayPresets('2026-12-31')[1]).toEqual({
        label: 'Tomorrow',
        date: '2027-01-01',
    });
});

test("picking the view's own dates returns to the view, and other dates are for the visit", () => {
    const stay = (from: string, to: string, view = fromToday) =>
        pickedStay(from, to, '2026-12-08', view).mode;

    expect(stay('2026-12-08', '')).toBe('default');
    expect(stay('2026-12-08', '2026-12-14')).toBe('custom');
    expect(stay('', '')).toBe('all');
    expect(
        pickedStay('', '', '2026-12-08', {
            dateOffsetDays: null,
            dateSpanDays: null,
        }).mode,
    ).toBe('default');
});

test("picking the view's own day clears the day filter", () => {
    const tomorrow = { dateOffsetDays: 1, dateSpanDays: null };

    expect(pickedDay('2026-12-09', '2026-12-08', tomorrow)).toBe('');
    expect(pickedDay('2026-12-08', '2026-12-08', tomorrow)).toBe('2026-12-08');
    expect(pickedDay('', '2026-12-08', tomorrow)).toBe('');
});

test('only quick dates and the dates of the view can be saved', () => {
    const stay = (from: string | null, to: string | null) =>
        canSaveDates(
            { day: '', stay: { mode: 'custom', from, to } },
            '2026-12-08',
            null,
        );
    const day = (picked: string, shown: string) =>
        canSaveDates(
            { day: picked, stay: { mode: 'default', from: null, to: null } },
            '2026-12-08',
            shown,
        );

    expect(stay('2026-12-08', '2026-12-14')).toBe(true);
    expect(stay('2026-12-20', '2026-12-25')).toBe(false);
    expect(stay(null, '2026-12-25')).toBe(false);
    expect(day('2026-12-09', '2026-12-09')).toBe(true);
    expect(day('2026-12-20', '2026-12-20')).toBe(false);
    expect(day('', '2026-12-11')).toBe(true);
});
