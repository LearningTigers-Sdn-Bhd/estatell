import type { BookingLine } from './booking-lines';

type Quote = App.Data.Reservations.BookingQuoteData;

/**
 * Why a line cannot be booked: the quote's refusals, or too few free units. Null when it can, or has no quote yet.
 */
export function lineError(
    quote: Quote | null,
    units: number,
    noneFree: string,
): string | null {
    if (quote === null) {
        return null;
    }

    const refusals = Object.values(quote.errors);

    if (refusals.length > 0) {
        return refusals.join(' ');
    }

    if (quote.available >= units) {
        return null;
    }

    return quote.available === 0
        ? noneFree
        : `Only ${quote.available} free for these dates.`;
}

/** What a line still needs before the server can price it. */
export function lineHint(line: BookingLine, dayUse: boolean): string {
    if (line.room_type_id === '' || line.rate_plan_id === '') {
        return 'Pick a room type and rate plan to see the price.';
    }

    if (dayUse && line.hours === '') {
        return 'Pick the hours to see the price.';
    }

    return line.child_ages.some((age) => age === '')
        ? "Fill in the children's ages to see the price."
        : 'Fill in the dates and guests to see the price.';
}

/**
 * Whether staff can change the price of a line. The server refuses a line it cannot price before it reads a typed
 * price, so only a priced line can. A price already typed stays open, to change or reset it.
 */
export function canChangePrice(
    quote: Quote | null,
    overrideTotal: string,
): boolean {
    return (quote?.lineTotal ?? null) !== null || overrideTotal !== '';
}

/**
 * Whether a line has its price. A day use line with an entered price is quoted at 0.00 until staff type one, so it
 * counts only once they have.
 */
export function hasPrice(
    quote: Quote | null | undefined,
    overrideTotal: string,
    entered: boolean,
): boolean {
    return (
        (quote?.lineTotal ?? null) !== null &&
        (!entered || overrideTotal !== '')
    );
}
