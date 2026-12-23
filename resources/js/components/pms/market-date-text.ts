type MarketDate = App.Data.Rates.MarketDateData;

/** `2026-12-25` as a local date, so it never shifts a day. */
function toDate(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function format(date: string, options: Intl.DateTimeFormatOptions): string {
    return toDate(date).toLocaleDateString('en-GB', options);
}

/** "December 2026", the heading a date sits under. */
export function monthHeading(date: string): string {
    return format(date, { month: 'long', year: 'numeric' });
}

/** The day and short month of the date tile. */
export function dayTile(date: string): { day: string; month: string } {
    return {
        day: format(date, { day: 'numeric' }),
        month: format(date, { month: 'short' }),
    };
}

/** "Friday" for one day, or "Sat 5 Dec to Thu 31 Dec, 27 days". */
export function dayText({
    startsOn,
    endsOn,
}: Pick<MarketDate, 'startsOn' | 'endsOn'>): string {
    if (startsOn === endsOn) {
        return format(startsOn, { weekday: 'long' });
    }

    const short = (date: string) =>
        format(date, {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
        }).replace(',', '');
    const days =
        Math.round((Date.parse(endsOn) - Date.parse(startsOn)) / 86_400_000) +
        1;

    return `${short(startsOn)} to ${short(endsOn)}, ${days} days`;
}

/**
 * Where a date counts. When most states have it, the few that do not are named instead, which is shorter to read.
 */
export function statesText(states: string[], allStates: string[]): string {
    if (states.length === 0) {
        return 'Everywhere';
    }

    const missing = allStates.filter((state) => !states.includes(state));

    return missing.length > 0 && missing.length < states.length
        ? `All states except ${missing.join(', ')}`
        : states.join(', ');
}
