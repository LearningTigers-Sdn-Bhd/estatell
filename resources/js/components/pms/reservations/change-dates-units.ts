type UnitOption = App.Data.Reservations.ReservationUnitOptionData;

type Stay = Pick<UnitOption, 'arrival' | 'departure'>;

/**
 * The units that can change dates together: Confirmed and overnight (a day use arrives and departs on one date). An
 * in-house unit has a locked arrival and can have a fee, so it changes alone.
 */
export function datesUnits(units: UnitOption[]): UnitOption[] {
    return units.filter(
        (unit) =>
            unit.status.value === 'confirmed' && unit.arrival < unit.departure,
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

/**
 * The first three names and how many are left: "B3, B7, B8 +5 more".
 */
export function shortList(names: string[]): string {
    const shown = names.slice(0, 3).join(', ');

    return names.length > 3 ? `${shown} +${names.length - 3} more` : shown;
}
