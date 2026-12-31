import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Refusable = { total: string | null; error: string | null };

/**
 * Asks the server what a payment comes to, 300 ms after the method or the amount changes. The answer to another url (a
 * trip payment in place of a folio payment) never shows for this one. While a new answer is on its way the last one
 * stays, so the form does not jump, but `isCurrent` is false and the form must not be sent. The quote is null without a
 * url, a method, an amount or an answer. A null method means there is none to choose, such as a refund to the original
 * method.
 */
export function usePaymentQuote<Quote extends Refusable>(
    url: string | null,
    methodId: string | null,
    amount: string,
): { quote: Quote | null; isCurrent: boolean } {
    const http = useHttp<{ payment_method_id: string; amount: string }, Quote>({
        payment_method_id: '',
        amount: '',
    });
    const [answer, setAnswer] = useState<{
        url: string;
        methodId: string | null;
        amount: string;
        quote: Quote;
    } | null>(null);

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
                .then(
                    (quote) =>
                        current && setAnswer({ url, methodId, amount, quote }),
                )
                .catch(() => current && setAnswer(null));
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The quote depends only on where it goes, the method and the amount.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url, methodId, amount]);

    return {
        quote: answer?.url === url ? answer.quote : null,
        isCurrent:
            answer?.url === url &&
            answer.methodId === methodId &&
            answer.amount === amount,
    };
}

/** Whether the quote has a total to collect, so the payment can be recorded. */
export function isQuoted<Quote extends Refusable>(
    quote: Quote | null,
): quote is Quote & { total: string } {
    return quote !== null && quote.error === null && quote.total !== null;
}
