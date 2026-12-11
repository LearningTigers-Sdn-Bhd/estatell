import { useSyncExternalStore } from 'react';

/** The screen by width: `phone` under `md`, `tablet` under `lg` and `desktop` from there, as in Tailwind. */
export type ScreenSize = 'phone' | 'tablet' | 'desktop';

type Query = {
    matches: () => boolean;
    subscribe: (run: () => void) => () => void;
};

function query(media: string): Query {
    const list =
        typeof window === 'undefined' ? undefined : window.matchMedia?.(media);

    return {
        matches: () => list?.matches ?? false,
        subscribe: (run) => {
            list?.addEventListener('change', run);

            return () => list?.removeEventListener('change', run);
        },
    };
}

const belowMd = query('(width < 48rem)');
const belowLg = query('(width < 64rem)');
/** The same screens as the `short` variant in app.css: a phone held sideways. */
const short = query('(width < 64rem) and (height < 31.25rem)');

function useQuery({ matches, subscribe }: Query): boolean {
    return useSyncExternalStore(subscribe, matches, () => false);
}

/** For sizes that JavaScript needs, such as grid columns. Use Tailwind's breakpoints for everything else. */
export function useScreenSize(): ScreenSize {
    const phone = useQuery(belowMd);
    const tablet = useQuery(belowLg);

    return phone ? 'phone' : tablet ? 'tablet' : 'desktop';
}

/** Whether the screen is a phone held sideways, as the `short` variant in app.css. */
export function useShortScreen(): boolean {
    return useQuery(short);
}
