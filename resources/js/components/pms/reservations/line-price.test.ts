import { expect, test } from 'vite-plus/test';
import { emptyLine } from './booking-lines';
import type { BookingLine } from './booking-lines';
import { canChangePrice, hasPrice, lineError, lineHint } from './line-price';

type Quote = App.Data.Reservations.BookingQuoteData;

const quote = (overrides: Partial<Quote> = {}): Quote => ({
    nights: [],
    unitTotal: '600.00',
    lineTotal: '600.00',
    addOnsTotal: '0.00',
    isOverridden: false,
    beds: 1,
    violations: [],
    available: 5,
    errors: {},
    ...overrides,
});
const line = (overrides: Partial<BookingLine> = {}): BookingLine => ({
    ...emptyLine(),
    ...overrides,
});
const NONE = 'No unit is free for these dates.';

test('a line says why it cannot be booked, the refusal before the free units', () => {
    expect(lineError(null, 1, NONE)).toBeNull();
    expect(lineError(quote(), 5, NONE)).toBeNull();
    expect(lineError(quote({ available: 0 }), 1, NONE)).toBe(NONE);
    expect(lineError(quote({ available: 2 }), 3, NONE)).toBe(
        'Only 2 free for these dates.',
    );
    expect(
        lineError(
            quote({ available: 0, errors: { form: 'No price for 2 guests.' } }),
            1,
            NONE,
        ),
    ).toBe('No price for 2 guests.');
});

test('a line without a price says what it still needs', () => {
    const picked = { room_type_id: '1', rate_plan_id: '2' };

    expect(lineHint(line({ room_type_id: '1' }), false)).toBe(
        'Pick a room type and rate plan to see the price.',
    );
    expect(lineHint(line(picked), true)).toBe(
        'Pick the hours to see the price.',
    );
    expect(lineHint(line({ ...picked, child_ages: ['4', ''] }), false)).toBe(
        "Fill in the children's ages to see the price.",
    );
    expect(lineHint(line({ ...picked, adults: '' }), false)).toBe(
        'Fill in the dates and guests to see the price.',
    );
});

test('only a priced line can change its price, and a typed price can always be reset', () => {
    const refused = quote({ lineTotal: null });

    expect(canChangePrice(quote(), '')).toBe(true);
    expect(canChangePrice(quote({ lineTotal: '0.00' }), '')).toBe(true);
    expect(canChangePrice(null, '')).toBe(false);
    expect(canChangePrice(refused, '')).toBe(false);
    expect(canChangePrice(refused, '500')).toBe(true);
});

test('an entered price counts only once it is typed', () => {
    const zero = quote({ lineTotal: '0.00' });

    expect(hasPrice(zero, '', false)).toBe(true);
    expect(hasPrice(zero, '', true)).toBe(false);
    expect(hasPrice(quote({ lineTotal: '150.00' }), '150', true)).toBe(true);
    expect(hasPrice(quote({ lineTotal: null }), '150', false)).toBe(false);
    expect(hasPrice(undefined, '', false)).toBe(false);
});
