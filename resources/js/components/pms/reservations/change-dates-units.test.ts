import { describe, expect, it } from 'vite-plus/test';
import {
    datesUnits,
    mainDatesUnits,
    shortList,
} from '@/components/pms/reservations/change-dates-units';

type UnitOption = App.Data.Reservations.ReservationUnitOptionData;

function unit(
    id: number,
    arrival: string,
    departure: string,
    status = 'confirmed',
): UnitOption {
    return {
        id,
        arrival,
        departure,
        status: { value: status },
    } as UnitOption;
}

const ids = (units: UnitOption[]) => units.map((one) => one.id);

describe('datesUnits', () => {
    it('keeps only Confirmed overnight units', () => {
        expect(
            ids(
                datesUnits([
                    unit(1, '2026-12-21', '2026-12-23'),
                    unit(2, '2026-12-21', '2026-12-23', 'checked_in'),
                    unit(3, '2026-12-21', '2026-12-23', 'cancelled'),
                    unit(4, '2026-12-21', '2026-12-21'),
                ]),
            ),
        ).toEqual([1]);
    });
});

describe('mainDatesUnits', () => {
    it('picks the units on the dates most of them share', () => {
        expect(
            ids(
                mainDatesUnits([
                    unit(1, '2026-12-20', '2026-12-23'),
                    unit(2, '2026-12-21', '2026-12-23'),
                    unit(3, '2026-12-21', '2026-12-23'),
                ]),
            ),
        ).toEqual([2, 3]);
    });

    it('takes the first dates on a tie and nothing from an empty list', () => {
        expect(
            ids(
                mainDatesUnits([
                    unit(1, '2026-12-20', '2026-12-23'),
                    unit(2, '2026-12-21', '2026-12-23'),
                ]),
            ),
        ).toEqual([1]);
        expect(mainDatesUnits([])).toEqual([]);
    });
});

describe('shortList', () => {
    it('names three and counts the rest', () => {
        expect(shortList(['B2', 'B3'])).toBe('B2, B3');
        expect(shortList(['B2', 'B3', 'B4', 'B5', 'B6'])).toBe(
            'B2, B3, B4 +2 more',
        );
    });
});
