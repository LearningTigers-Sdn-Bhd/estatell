type UnitOption = App.Data.Reservations.ReservationUnitOptionData;

type Stay = Pick<UnitOption, 'arrival' | 'departure'>;

/** A unit picked in the form, from the unit list or the open unit. */
export type PickedUnit = Stay & { id: number; status: { value: string } };

/**
 * The units that can change dates together: Confirmed or in house, and overnight (a day use arrives and departs on
 * one date).
 */
export function datesUnits(units: UnitOption[]): UnitOption[] {
    return units.filter(
        (unit) =>
            ['confirmed', 'checked_in'].includes(unit.status.value) &&
            unit.arrival < unit.departure,
    );
}

export function sameStay(first: Stay, second: Stay): boolean {
    return (
        first.arrival === second.arrival && first.departure === second.departure
    );
}

/**
 * The units on the dates most of them share, for the group button. On a tie, the dates of the first unit in the list.
 */
export function mainDatesUnits(units: UnitOption[]): UnitOption[] {
    return units
        .map((unit) => units.filter((other) => sameStay(unit, other)))
        .reduce<UnitOption[]>(
            (most, group) => (group.length > most.length ? group : most),
            [],
        );
}

export function isInHouse(unit: PickedUnit): boolean {
    return unit.status.value === 'checked_in';
}

/**
 * Why the arrival cannot change, or null when it can: one checked-in unit among the picked ones locks it for all.
 */
export function lockedArrivalNote(picked: PickedUnit[]): string | null {
    if (!picked.some(isInHouse)) {
        return null;
    }

    if (picked.length === 1) {
        return 'Already checked in. You can only change the departure.';
    }

    return [
        picked.every(isInHouse)
            ? 'These guests have checked in.'
            : 'Some guests have checked in.',
        ...(picked.some((unit) => unit.arrival !== picked[0].arrival)
            ? ['Each unit keeps its own arrival date.']
            : []),
        'You can only change the departure.',
    ].join(' ');
}

/**
 * The first three names and how many are left: "B3, B7, B8 +5 more".
 */
export function shortList(names: string[]): string {
    const shown = names.slice(0, 3).join(', ');

    return names.length > 3 ? `${shown} +${names.length - 3} more` : shown;
}
