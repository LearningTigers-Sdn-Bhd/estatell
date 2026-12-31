import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Refusable = { total: string | null; error: string | null };

/**
 * Asks the server what a payment comes to, 300 ms after the method or the amount changes. The answer to another url (a
 * trip payment in place of a folio payment) never shows for this one. Null without a url, a method, an amount or an
 * answer. A null method means there is none to choose, such as a refund to the original method.
 */
export function usePaymentQuote<Quote extends Refusable>(
    url: string | null,
    methodId: string | null,
    amount: string,
): Quote | null {
    const http = useHttp<{ payment_method_id: string; amount: string }, Quote>({
        payment_method_id: '',
        amount: '',
    });
    const [answer, setAnswer] = useState<{ url: string; quote: Quote } | null>(
        null,
    );

    useEffect(() => {
        if (url === null || methodId === '' || amount === '') {
            setAnswer(null);

            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            http.transform(() => ({
                payment_method_id: methodId ?? '',
                amount,
            }));
            http.submit('post', url)
                .then((quote) => current && setAnswer({ url, quote }))
                .catch(() => current && setAnswer(null));
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The quote depends only on where it goes, the method and the amount.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url, methodId, amount]);

    return answer?.url === url ? answer.quote : null;
}

/** Whether the quote has a total to collect, so the payment can be recorded. */
export function isQuoted<Quote extends Refusable>(
    quote: Quote | null,
): quote is Quote & { total: string } {
    return quote !== null && quote.error === null && quote.total !== null;
}
