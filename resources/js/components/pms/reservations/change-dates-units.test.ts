import { describe, expect, it } from 'vite-plus/test';
import {
    datesUnits,
    lockedArrivalNote,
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
    it('keeps the Confirmed and checked-in overnight units', () => {
        expect(
            ids(
                datesUnits([
                    unit(1, '2026-12-21', '2026-12-23'),
                    unit(2, '2026-12-21', '2026-12-23', 'checked_in'),
                    unit(3, '2026-12-21', '2026-12-23', 'cancelled'),
                    unit(4, '2026-12-21', '2026-12-21'),
                ]),
            ),
        ).toEqual([1, 2]);
    });
});

describe('lockedArrivalNote', () => {
    const confirmed = unit(1, '2026-12-08', '2026-12-11');
    const inHouse = unit(2, '2026-12-08', '2026-12-11', 'checked_in');
    const earlier = unit(3, '2026-12-07', '2026-12-11', 'checked_in');

    it('is null while no picked unit is checked in', () => {
        expect(lockedArrivalNote([])).toBeNull();
        expect(lockedArrivalNote([confirmed])).toBeNull();
    });

    it('says who locks the arrival and when arrivals differ', () => {
        expect(lockedArrivalNote([inHouse])).toBe(
            'Already checked in. You can only change the departure.',
        );
        expect(lockedArrivalNote([confirmed, inHouse])).toBe(
            'Some guests have checked in. You can only change the departure.',
        );
        expect(lockedArrivalNote([inHouse, earlier])).toBe(
            'These guests have checked in. Each unit keeps its own arrival date. You can only change the departure.',
        );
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
