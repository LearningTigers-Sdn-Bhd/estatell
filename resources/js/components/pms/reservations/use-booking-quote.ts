import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { quotePayload } from '@/components/pms/reservations/booking-lines';
import type {
    BookingLine,
    QuoteParty,
} from '@/components/pms/reservations/booking-lines';
import { dayUseQuotePayload } from '@/components/pms/reservations/day-use';
import { quote as quoteRoute } from '@/routes/reservations';

type Quote = App.Data.Reservations.BookingQuoteData;
type Payload =
    | ReturnType<typeof quotePayload>
    | ReturnType<typeof dayUseQuotePayload>;

/**
 * Asks the server what a line costs. The request waits for a pause in typing, answers are cached by what was asked,
 * and a slow answer to an older request never replaces a newer one. A line that cannot be quoted yet has no quote.
 * A day use line passes its start time and is quoted by hours. A line on a package plan passes the booking's whole
 * party, so a pax tier counts every room. A refused request (422) leaves the line with no quote.
 */
export function useBookingQuote(
    line: BookingLine,
    arrival: string,
    departure: string,
    isBed: boolean,
    quotable: boolean,
    dayUseStart: string | null = null,
    party: QuoteParty | null = null,
): { quote: Quote | null; loading: boolean } {
    const [quote, setQuote] = useState<Quote | null>(null);
    const [loading, setLoading] = useState(false);
    const payload = useRef<Payload | null>(null);
    const cache = useRef(new Map<string, Quote>());
    const latest = useRef(0);
    // `useHttp` reads its data argument once, as the starting data, so the payload goes in through `transform`.
    const http = useHttp<Payload, Quote>(
        'post',
        quoteRoute.url(),
        {} as Payload,
    );
    const submit = http.submit;
    const { transform } = http;
    const key = quotable
        ? JSON.stringify(
              dayUseStart === null
                  ? {
                        ...quotePayload(line, arrival, departure, isBed),
                        ...(party === null || party.adults < 1
                            ? {}
                            : { party }),
                    }
                  : dayUseQuotePayload(line, arrival, dayUseStart),
          )
        : '';

    useEffect(() => {
        const request = ++latest.current;

        if (key === '') {
            setQuote(null);
            setLoading(false);

            return;
        }

        const cached = cache.current.get(key);

        if (cached) {
            setQuote(cached);
            setLoading(false);

            return;
        }

        setLoading(true);

        const timeout = setTimeout(() => {
            payload.current = JSON.parse(key) as Payload;
            transform(() => payload.current as Payload);
            submit()
                .then((response) => {
                    // A 422 resolves with no data rather than rejecting.
                    if (response === undefined) {
                        if (request === latest.current) {
                            setQuote(null);
                        }

                        return;
                    }

                    cache.current.set(key, response);

                    if (request === latest.current) {
                        setQuote(response);
                    }
                })
                .catch(() => {
                    if (request === latest.current) {
                        setQuote(null);
                    }
                })
                .finally(() => {
                    if (request === latest.current) {
                        setLoading(false);
                    }
                });
        }, 400);

        return () => clearTimeout(timeout);
    }, [key, submit, transform]);

    return { quote, loading };
}
