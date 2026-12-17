import { useEffect, useState } from 'react';
import { nightAvailability, quote } from '@/routes/reservations';
import { addDays } from './booking-lines';

/** Free units by room type id, then by `Y-m-d` night. */
type Nights = Record<string, Record<string, number>>;

function firstOfMonth(date: string): string {
    return `${date.slice(0, 7)}-01`;
}

function nextMonth(month: string, count: number): string {
    const [year, monthNumber] = month.split('-').map(Number);
    const next = new Date(Date.UTC(year, monthNumber - 1 + count, 1));

    return next.toISOString().slice(0, 10);
}

/**
 * The free units of each night at the trip's lodges, loaded two months at a time from each lodge's own
 * `reservations.night-availability` as rows and calendars ask for them. Display only: the server checks again on save.
 */
export function useNightAvailability() {
    const [loaded, setLoaded] = useState<Record<string, Nights>>({});
    const [asked, setAsked] = useState<Set<string>>(new Set());

    /** Load the two months from `date`'s month at a lodge, once. */
    const ensure = (code: string, date: string) => {
        if (!code || !date) {
            return;
        }

        const from = firstOfMonth(date);
        const key = `${code}|${from}`;

        if (asked.has(key)) {
            return;
        }

        setAsked((current) => new Set(current).add(key));
        fetch(
            nightAvailability.url(code, {
                query: { from, to: nextMonth(from, 2) },
            }),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        )
            .then((response) =>
                response.ok ? (response.json() as Promise<Nights>) : null,
            )
            .then((body) => {
                if (body) {
                    setLoaded((current) => ({ ...current, [key]: body }));
                }
            })
            .catch(() => undefined);
    };

    const free = (
        code: string,
        roomTypeId: string,
        night: string,
    ): number | null => {
        const months = [
            firstOfMonth(night),
            nextMonth(firstOfMonth(night), -1),
        ];

        for (const month of months) {
            const value = loaded[`${code}|${month}`]?.[roomTypeId]?.[night];

            if (value !== undefined) {
                return value;
            }
        }

        return null;
    };

    /** The nights of the loaded months where fewer than `needed` units of the room type are free. */
    const soldOut = (
        code: string,
        roomTypeId: string,
        needed: number,
    ): Set<string> => {
        const nights = new Set<string>();

        for (const [key, byType] of Object.entries(loaded)) {
            if (!key.startsWith(`${code}|`)) {
                continue;
            }

            for (const [night, count] of Object.entries(
                byType[roomTypeId] ?? {},
            )) {
                if (count < needed) {
                    nights.add(night);
                }
            }
        }

        return nights;
    };

    /** The fewest units free on any night of the stay, or null until every night is loaded. */
    const freeForStay = (
        code: string,
        roomTypeId: string,
        arrival: string,
        departure: string,
    ): number | null => {
        if (!arrival || !departure || arrival >= departure) {
            return null;
        }

        let fewest: number | null = null;

        for (
            let night = arrival;
            night < departure;
            night = addDays(night, 1)
        ) {
            const value = free(code, roomTypeId, night);

            if (value === null) {
                return null;
            }

            fewest = fewest === null ? value : Math.min(fewest, value);
        }

        return fewest;
    };

    return { ensure, soldOut, freeForStay };
}

/** One paid stay to price at its lodge: each room's party on the stay's plan and room type. */
export type StayToQuote = {
    key: string;
    code: string;
    ratePlanId: string;
    roomTypeId: string;
    arrival: string;
    departure: string;
    rooms: {
        adults: number;
        childAges: number[];
        roomTypeId: string;
        isBed: boolean;
    }[];
};

type QuoteParty = { adults: number; childAges: number[]; beds: number };

/**
 * The quote calls of one room: the room for its party, or, for a room type sold by the bed, one bed for each adult and
 * a bed of its own for each child, as the server books it (`PackageLineInputData::forRoom`).
 */
export function quoteParties(room: StayToQuote['rooms'][number]): QuoteParty[] {
    if (!room.isBed) {
        return [{ adults: room.adults, childAges: room.childAges, beds: 1 }];
    }

    return [
        ...(room.adults > 0
            ? [{ adults: 1, childAges: [], beds: room.adults }]
            : []),
        ...room.childAges.map((age) => ({
            adults: 0,
            childAges: [age],
            beds: 1,
        })),
    ];
}

export type StayQuote = {
    total: string | null;
    error: string | null;
    loading: boolean;
};

function xsrfToken(): string | undefined {
    const token = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    return token ? decodeURIComponent(token) : undefined;
}

/**
 * Each paid stay's price, from its own lodge's booking form quote (`reservations.quote`), one call per room, 300 ms after
 * the stay last changed. A refusal (no rate, a restriction, nothing free) comes back as the stay's error. Display only.
 */
export function useStayQuotes(stays: StayToQuote[]): Record<string, StayQuote> {
    const [quotes, setQuotes] = useState<Record<string, StayQuote>>({});
    const signature = JSON.stringify(stays);

    useEffect(() => {
        const ready = stays.filter(
            (stay) =>
                stay.ratePlanId &&
                stay.roomTypeId &&
                stay.arrival &&
                stay.departure &&
                stay.arrival < stay.departure,
        );
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            ready.forEach((stay) => {
                setQuotes((current) => ({
                    ...current,
                    [stay.key]: {
                        total: current[stay.key]?.total ?? null,
                        error: null,
                        loading: true,
                    },
                }));
                Promise.all(
                    stay.rooms.flatMap((room) =>
                        quoteParties(room).map((party) =>
                            fetch(quote.url(stay.code), {
                                method: 'POST',
                                credentials: 'same-origin',
                                signal: controller.signal,
                                headers: {
                                    Accept: 'application/json',
                                    'Content-Type': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    ...(xsrfToken()
                                        ? {
                                              'X-XSRF-TOKEN':
                                                  xsrfToken() as string,
                                          }
                                        : {}),
                                },
                                body: JSON.stringify({
                                    room_type_id:
                                        room.roomTypeId || stay.roomTypeId,
                                    rate_plan_id: stay.ratePlanId,
                                    arrival_date: stay.arrival,
                                    departure_date: stay.departure,
                                    adults: party.adults,
                                    child_ages: party.childAges,
                                    beds: party.beds,
                                }),
                            }).then(
                                (response) =>
                                    response.json() as Promise<
                                        App.Data.Reservations.BookingQuoteData & {
                                            message?: string;
                                            errors?: Record<
                                                string,
                                                string | string[]
                                            >;
                                        }
                                    >,
                            ),
                        ),
                    ),
                )
                    .then((answers) => {
                        const refused = answers.find(
                            (answer) =>
                                answer.lineTotal === null ||
                                answer.lineTotal === undefined,
                        );
                        const message = refused
                            ? String(
                                  Object.values(
                                      refused.errors ?? {},
                                  ).flat()[0] ??
                                      refused.message ??
                                      'This stay cannot be priced.',
                              )
                            : null;
                        const total = refused
                            ? null
                            : answers
                                  .reduce(
                                      (sum, answer) =>
                                          sum + Number(answer.lineTotal),
                                      0,
                                  )
                                  .toFixed(2);

                        setQuotes((current) => ({
                            ...current,
                            [stay.key]: {
                                total,
                                error: message,
                                loading: false,
                            },
                        }));
                    })
                    .catch(() => undefined);
            });
        }, 300);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
        // The quotes follow what each stay asks for, not the array's identity.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [signature]);

    return quotes;
}
