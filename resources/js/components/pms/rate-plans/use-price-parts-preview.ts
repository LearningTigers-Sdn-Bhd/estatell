import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export type PricePartsPreviewRow = {
    amount: string;
    parts: { charge_item_id: number | null; amount: string }[];
};
type Preview = App.Data.Rates.PricePartsPreviewData;

/**
 * The hotel's own part, the tax and the total of each price while staff type, worked out by the server 300 ms after a
 * change. Nothing is asked while the package has no parts. A slow answer never replaces a newer one: an answer shows
 * only while the prices on screen are the ones it was asked for.
 */
export function usePricePartsPreview(
    url: string,
    rows: PricePartsPreviewRow[],
    enabled: boolean,
): (Preview | null)[] {
    const http = useHttp<
        { rows: PricePartsPreviewRow[] },
        { rows: (Preview | null)[] }
    >({ rows: [] });
    const key = enabled ? JSON.stringify(rows) : null;
    const [answer, setAnswer] = useState<{
        key: string | null;
        rows: (Preview | null)[];
    }>({ key: null, rows: [] });

    useEffect(() => {
        if (key === null) {
            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            http.transform(() => ({ rows: JSON.parse(key) }));
            http.submit('post', url)
                .then(
                    (response) =>
                        current &&
                        setAnswer({ key, rows: response?.rows ?? [] }),
                )
                .catch(() => current && setAnswer({ key, rows: [] }));
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The preview depends only on the url and the prices.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url, key]);

    return key !== null && answer.key === key ? answer.rows : [];
}
