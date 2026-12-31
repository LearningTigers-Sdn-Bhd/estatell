import { expect, test } from 'vite-plus/test';
import { editingFromNight, isoWeekdayOf } from './rate-night';

type SavedPrices = App.Data.Rates.RatePlanSavedPricesData;
type Cell = App.Data.Rates.RateCalendarCellData;

const cell: Cell = {
    date: '2026-10-15',
    amount: '200.00',
    minStay: 2,
    maxStay: null,
    closedToArrival: false,
    closedToDeparture: false,
    stopSell: false,
    occupancy: [],
    arrivalNotAllowed: false,
    hours: [],
    guestPrices: [],
    dynamicAmount: null,
};

const saved = (cells: Cell[]): SavedPrices => ({
    from: '2026-10-15',
    to: '2026-10-15',
    dates: ['2026-10-15'],
    roomTypes: [
        {
            id: 7,
            name: 'Deluxe',
            baseOccupancy: 2,
            maxAdults: 3,
            availability: [],
            plans: [
                {
                    id: 3,
                    name: 'Room Only',
                    pricingBasis: 'per_room',
                    derived: false,
                    followsId: null,
                    followsName: null,
                    derivation: null,
                    derivationValue: null,
                    fixedNights: null,
                    packageUnit: null,
                    inclusions: [],
                    cells,
                },
            ],
        },
    ],
});

test('the iso weekday of a date, Monday 1 to Sunday 7', () => {
    expect(isoWeekdayOf('2026-10-12')).toBe(1);
    expect(isoWeekdayOf('2026-10-15')).toBe(4);
    expect(isoWeekdayOf('2026-10-18')).toBe(7);
});

test('the sheet edits the night of the plan and room type', () => {
    const editing = editingFromNight(saved([cell]), {
        ratePlanId: 3,
        roomTypeId: 7,
        date: '2026-10-15',
    });

    expect(editing?.roomType.name).toBe('Deluxe');
    expect(editing?.plan.name).toBe('Room Only');
    expect(editing?.cell?.minStay).toBe(2);
    expect(editing?.target).toEqual({
        ratePlanId: 3,
        pricingBasis: 'per_room',
        roomTypeId: 7,
        date: '2026-10-15',
        isoWeekday: 4,
    });
    expect(editing?.staged).toBeUndefined();
});

test('a night with no price opens an empty cell, so it can be priced', () => {
    const editing = editingFromNight(saved([]), {
        ratePlanId: 3,
        roomTypeId: 7,
        date: '2026-10-15',
    });

    expect(editing).not.toBeNull();
    expect(editing?.cell).toBeUndefined();
});

test('a plan that does not sell the room type opens nothing', () => {
    expect(
        editingFromNight(saved([cell]), {
            ratePlanId: 3,
            roomTypeId: 8,
            date: '2026-10-15',
        }),
    ).toBeNull();
    expect(
        editingFromNight(saved([cell]), {
            ratePlanId: 4,
            roomTypeId: 7,
            date: '2026-10-15',
        }),
    ).toBeNull();
});
