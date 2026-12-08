import { expect, test } from 'vite-plus/test';
import {
    activeFilterCount,
    differsFromView,
    exportRange,
    isDescending,
    sortField,
    sortValue,
    hasActiveFilters,
    reservationQuery,
    resetFilters,
    stayValue,
    tabQuery,
} from './reservation-query';
import type { ReservationFilters, ViewDefaults } from './reservation-query';

const clean: ReservationFilters = {
    search: '',
    tab: 'all',
    statuses: [],
    sources: [],
    companies: [],
    salesPeople: [],
    marketSegments: [],
    remarks: [],
    movement: '',
    day: '',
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
        sources: ['3', '5'],
        companies: ['7', '8'],
        salesPeople: ['2'],
        marketSegments: ['4'],
        remarks: ['dietary', 'payment'],
        stay: { mode: 'custom', from: '2026-10-12', to: null },
    };

    expect(reservationQuery({ filters, sort: '-total', view: 'list' })).toEqual(
        {
            filter: {
                search: 'tan',
                statuses: 'confirmed,cancelled',
                source: '3,5',
                company: '7,8',
                sales_person: '2',
                segment: '4',
                remark: 'dietary,payment',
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

test('reset keeps the tab and clears everything else', () => {
    const filters: ReservationFilters = {
        search: 'tan',
        tab: 'in_house',
        statuses: ['completed'],
        sources: ['3'],
        companies: ['7'],
        salesPeople: ['8'],
        marketSegments: ['9'],
        remarks: ['payment'],
        movement: 'all',
        day: '2026-10-11',
        stay: { mode: 'all', from: null, to: null },
    };

    expect(resetFilters(filters)).toEqual({
        search: '',
        tab: 'in_house',
        statuses: [],
        sources: [],
        companies: [],
        salesPeople: [],
        marketSegments: [],
        remarks: [],
        movement: '',
        day: '',
        stay: { mode: 'default', from: null, to: null },
    });
});

test('a screen differs from its view by Status, source, remarks, dates or sort, never by search or tab', () => {
    const differs = (
        changes: Partial<ReservationFilters>,
        sort = 'arrival',
        isMovement = false,
    ) => differsFromView({ ...clean, ...changes }, sort, undefined, isMovement);

    expect(differs({})).toBe(false);
    expect(differs({ tab: 'in_house', search: 'tan' })).toBe(false);
    expect(differs({ statuses: ['cancelled'] })).toBe(true);
    expect(differs({ sources: ['3'] })).toBe(true);
    expect(differs({ companies: ['7'] })).toBe(true);
    expect(differs({ remarks: ['dietary'] })).toBe(true);
    expect(differs({ stay: { mode: 'all', from: null, to: null } })).toBe(true);
    expect(differs({}, '-total')).toBe(true);
    expect(differs({ movement: 'all' })).toBe(false);
    expect(differs({ movement: 'all' }, 'arrival', true)).toBe(true);
    expect(hasActiveFilters({ ...clean, search: 'tan' })).toBe(true);
});

test('the Filters count has one per filter set in the row, and skips search and hidden filters', () => {
    const shown = { status: true, stay: true };

    expect(activeFilterCount(clean, shown)).toBe(0);
    expect(activeFilterCount({ ...clean, search: 'tan' }, shown)).toBe(0);

    const filters: ReservationFilters = {
        ...clean,
        statuses: ['confirmed', 'cancelled'],
        sources: ['3'],
        remarks: ['housekeeping'],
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
            filters: { ...clean, tab: 'arrivals', movement: 'all' },
            sort: 'arrival',
            view: 'cards',
        }),
    ).toEqual({ filter: { tab: 'arrivals', movement: 'all' } });
    expect(
        reservationQuery({
            filters: { ...clean, tab: 'arrivals' },
            sort: 'arrival',
            view: 'cards',
        }),
    ).toEqual({ filter: { tab: 'arrivals' } });
    expect(
        activeFilterCount(
            { ...clean, movement: 'all' },
            { status: true, stay: true },
        ),
    ).toBe(0);
});

/** The Diet view: every status but Cancelled, and dietary remarks. */
const diet: ViewDefaults = {
    statuses: ['confirmed', 'in_house', 'completed'],
    sources: [],
    companies: [],
    salesPeople: [],
    marketSegments: [],
    remarks: ['dietary'],
    movement: '',
    sort: 'arrival',
    groupBy: 'none',
};

const onDiet: ReservationFilters = {
    ...clean,
    tab: 'diet',
    statuses: ['in_house', 'confirmed', 'completed'],
    remarks: ['dietary'],
};

test("the open view's own values stay out of the query", () => {
    expect(
        reservationQuery({
            filters: onDiet,
            sort: 'arrival',
            view: 'cards',
            defaults: diet,
        }),
    ).toEqual({ filter: { tab: 'diet' } });
    expect(differsFromView(onDiet, 'arrival', diet)).toBe(false);
    expect(activeFilterCount(onDiet, { status: true, stay: true }, diet)).toBe(
        0,
    );
});

test('a filter cleared where the view sets one is sent as any, and To do as todo', () => {
    expect(
        reservationQuery({
            filters: { ...onDiet, statuses: [], remarks: [] },
            sort: 'arrival',
            view: 'cards',
            defaults: diet,
        }),
    ).toEqual({ filter: { tab: 'diet', statuses: 'any', remark: 'any' } });
    expect(
        reservationQuery({
            filters: { ...clean, tab: 'arrivals' },
            sort: '-booked',
            view: 'cards',
            defaults: {
                ...diet,
                statuses: [],
                remarks: [],
                movement: 'all',
                sort: '-booked',
            },
        }),
    ).toEqual({ filter: { tab: 'arrivals', movement: 'todo' } });
});

test('reset returns to the open view', () => {
    expect(
        resetFilters({ ...onDiet, search: 'tan', remarks: [] }, diet),
    ).toEqual({
        ...onDiet,
        statuses: diet.statuses,
        stay: { mode: 'default', from: null, to: null },
    });
});

test('another tab keeps what the page changed, without the Status filter or the open tab', () => {
    const state = {
        filters: { ...onDiet, search: 'tan', statuses: [], sources: ['3'] },
        sort: 'arrival',
        view: 'list' as const,
        defaults: diet,
    };

    expect(tabQuery(state, 'in_house')).toEqual({
        filter: { tab: 'in_house', search: 'tan', source: '3' },
        view: 'list',
    });
    expect(tabQuery({ ...state, filters: onDiet }, 'all')).toEqual({
        view: 'list',
    });
});

function filters(stay: ReservationFilters['stay']): ReservationFilters {
    return {
        search: '',
        tab: 'all',
        statuses: [],
        sources: [],
        companies: [],
        salesPeople: [],
        marketSegments: [],
        remarks: [],
        movement: '',
        day: '',
        stay,
    };
}

test('the picked day is kept on every tab, and counts only on arrivals and departures', () => {
    const picked = { ...clean, tab: 'arrivals', day: '2026-10-11' };
    const state = {
        filters: picked,
        sort: 'arrival',
        view: 'cards' as const,
    };

    expect(tabQuery(state, 'departures')).toEqual({
        filter: { tab: 'departures', day: '2026-10-11' },
    });
    expect(activeFilterCount(picked, { status: false, stay: false })).toBe(1);
    expect(activeFilterCount(picked, { status: true, stay: true })).toBe(0);
    expect(differsFromView(picked, 'arrival', undefined, true)).toBe(true);
    expect(differsFromView(picked, 'arrival')).toBe(false);
});

test('arrivals and departures export their day', () => {
    expect(
        exportRange(
            filters({ mode: 'all', from: null, to: null }),
            '2026-12-08',
        ),
    ).toEqual({ from: '2026-12-08', to: '2026-12-08' });
});

test('all dates cannot export', () => {
    expect(
        exportRange(filters({ mode: 'all', from: null, to: null }), null),
    ).toHaveProperty('blocked');
});

test('an open end becomes 366 days from the other end', () => {
    expect(
        exportRange(
            filters({ mode: 'default', from: '2026-12-08', to: null }),
            null,
        ),
    ).toEqual({ from: '2026-12-08', to: '2027-12-08' });
    expect(
        exportRange(
            filters({ mode: 'custom', from: null, to: '2026-12-31' }),
            null,
        ),
    ).toEqual({ from: '2025-12-31', to: '2026-12-31' });
});

test('a range longer than 366 days cannot export', () => {
    expect(
        exportRange(
            filters({ mode: 'custom', from: '2026-01-01', to: '2027-01-01' }),
            null,
        ),
    ).toEqual({ from: '2026-01-01', to: '2027-01-01' });
    expect(
        exportRange(
            filters({ mode: 'custom', from: '2026-01-01', to: '2027-01-02' }),
            null,
        ),
    ).toHaveProperty('blocked');
});

test('the grouping is kept in the query and on the other tabs, and none adds nothing', () => {
    const state = {
        filters: clean,
        sort: 'arrival',
        view: 'cards',
    } as const;

    expect(reservationQuery({ ...state, groupBy: 'none' })).toEqual({});
    expect(reservationQuery({ ...state, groupBy: 'source' })).toEqual({
        group_by: 'source',
    });
    expect(tabQuery({ ...state, groupBy: 'source' }, 'arrivals')).toEqual({
        group_by: 'source',
        filter: { tab: 'arrivals' },
    });
});

test('a view keeps its grouping: the query has only another one, and none clears it', () => {
    const defaults: ViewDefaults = { ...diet, groupBy: 'status' };
    const state = {
        filters: onDiet,
        sort: 'arrival',
        view: 'cards',
        defaults,
    } as const;

    expect(reservationQuery({ ...state, groupBy: 'status' }).group_by).toBe(
        undefined,
    );
    expect(reservationQuery({ ...state, groupBy: 'none' }).group_by).toBe(
        'none',
    );
    expect(differsFromView(onDiet, 'arrival', defaults)).toBe(false);
    expect(differsFromView(onDiet, 'arrival', defaults, false, 'status')).toBe(
        false,
    );
    expect(differsFromView(onDiet, 'arrival', defaults, false, 'none')).toBe(
        true,
    );
});
