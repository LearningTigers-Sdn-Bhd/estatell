import { expect, test } from 'vite-plus/test';
import {
    activeFilterCount,
    canResetFilters,
    isDescending,
    sortField,
    sortValue,
    hasActiveFilters,
    reservationQuery,
    resetFilters,
    stayValue,
} from './reservation-query';
import type { ReservationFilters } from './reservation-query';

const clean: ReservationFilters = {
    search: '',
    status: '',
    statuses: [],
    source: '',
    remark: '',
    movement: '',
    stay: { mode: 'default', from: '2026-10-10', to: null },
};

test('a clean state gives an empty query', () => {
    expect(
        reservationQuery({ filters: clean, sort: 'arrival', view: 'cards' }),
    ).toEqual({});
    expect(hasActiveFilters(clean)).toBe(false);
});

test('filters, sort and view are kept in the query', () => {
    const filters: ReservationFilters = {
        ...clean,
        search: 'tan',
        statuses: ['confirmed', 'cancelled'],
        source: '3',
        remark: 'dietary',
        stay: { mode: 'custom', from: '2026-10-12', to: null },
    };

    expect(reservationQuery({ filters, sort: '-total', view: 'list' })).toEqual(
        {
            filter: {
                search: 'tan',
                statuses: 'confirmed,cancelled',
                source: '3',
                remark: 'dietary',
                stay: '2026-10-12_',
            },
            sort: '-total',
            view: 'list',
        },
    );
    expect(hasActiveFilters(filters)).toBe(true);
});

test('stay values cover the default, all dates and both ends', () => {
    expect(stayValue(clean.stay)).toBeUndefined();
    expect(stayValue({ mode: 'all', from: null, to: null })).toBe('all');
    expect(
        stayValue({ mode: 'custom', from: '2026-10-01', to: '2026-10-31' }),
    ).toBe('2026-10-01_2026-10-31');
});

test('reset keeps the tab and its mode and clears everything else', () => {
    const filters: ReservationFilters = {
        search: 'tan',
        status: 'in_house',
        statuses: ['completed'],
        source: '3',
        remark: 'payment',
        movement: 'all',
        stay: { mode: 'all', from: null, to: null },
    };

    expect(resetFilters(filters)).toEqual({
        search: '',
        status: 'in_house',
        statuses: [],
        source: '',
        remark: '',
        movement: 'all',
        stay: { mode: 'default', from: null, to: null },
    });
});

test('reset is offered only when search, Status, source, remarks or stay differ from the default', () => {
    expect(canResetFilters(clean)).toBe(false);
    expect(canResetFilters({ ...clean, status: 'in_house' })).toBe(false);
    expect(canResetFilters({ ...clean, statuses: ['cancelled'] })).toBe(true);
    expect(canResetFilters({ ...clean, search: 'tan' })).toBe(true);
    expect(canResetFilters({ ...clean, source: '3' })).toBe(true);
    expect(canResetFilters({ ...clean, remark: 'dietary' })).toBe(true);
    expect(
        canResetFilters({
            ...clean,
            stay: { mode: 'all', from: null, to: null },
        }),
    ).toBe(true);
});

test('the Filters count has one per filter set in the row, and skips search and hidden filters', () => {
    const shown = { status: true, stay: true };

    expect(activeFilterCount(clean, shown)).toBe(0);
    expect(activeFilterCount({ ...clean, search: 'tan' }, shown)).toBe(0);

    const filters: ReservationFilters = {
        ...clean,
        statuses: ['confirmed', 'cancelled'],
        source: '3',
        remark: 'housekeeping',
        stay: { mode: 'all', from: null, to: null },
    };

    expect(activeFilterCount(filters, shown)).toBe(4);
    expect(activeFilterCount(filters, { status: false, stay: false })).toBe(2);
});

test('a sort value splits into its field and direction and back', () => {
    expect(sortField('-arrival')).toBe('arrival');
    expect(sortField('total')).toBe('total');
    expect(isDescending('-arrival')).toBe(true);
    expect(isDescending('total')).toBe(false);
    expect(sortValue('balance', true)).toBe('-balance');
    expect(sortValue('balance', false)).toBe('balance');
});

test('the Everyone mode is kept in the query, and To do adds nothing', () => {
    expect(
        reservationQuery({
            filters: { ...clean, status: 'arrivals', movement: 'all' },
            sort: 'arrival',
            view: 'cards',
        }),
    ).toEqual({ filter: { status: 'arrivals', movement: 'all' } });
    expect(
        reservationQuery({
            filters: { ...clean, status: 'arrivals' },
            sort: 'arrival',
            view: 'cards',
        }),
    ).toEqual({ filter: { status: 'arrivals' } });
    expect(
        activeFilterCount(
            { ...clean, movement: 'all' },
            { status: true, stay: true },
        ),
    ).toBe(0);
});
