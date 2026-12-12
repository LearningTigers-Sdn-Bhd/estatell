/**
 * The page a record page (a reservation, guest, company, invoice) was opened from, for its back arrow. The app
 * notes the page staff leave on each full GET visit; the record page keeps the last one from outside the record in
 * session storage, so tabs, saves and reloads inside the record keep it. See docs/routing.md#back-arrow-on-record-pages.
 */
export type CameFrom = { href: string; label: string };

type Entry = CameFrom & { at: number };

type Entries = Record<string, Entry>;

type Store = Pick<Storage, 'getItem' | 'setItem'>;

const STORAGE_KEY = 'came-from';

/** The most records kept; the oldest go first. */
export const MAX_ENTRIES = 50;

let lastLeft: CameFrom | null = null;

/** The path part of a URL or path, without the query. */
function pathOf(url: string): string {
    return new URL(url, 'http://localhost').pathname.replace(/\/+$/, '');
}

/** True for a path in this app. `//host` and `/\host` open another site, so they never count. */
export function isAppPath(href: string): boolean {
    return /^\/(?![/\\])/.test(href);
}

/** True when `url` is the record at `base` or one of its pages (`/reservations/12/folio` is inside `/reservations/12`). */
export function isInsideRecord(url: string, base: string): boolean {
    const path = pathOf(url);
    const root = pathOf(base);

    return path === root || path.startsWith(`${root}/`);
}

/** The page's own title, without the " - App" suffix the app adds. A page with no title of its own has none. */
export function pageTitle(documentTitle: string, appName: string): string {
    const suffix = ` - ${appName}`;
    const title = (
        documentTitle.endsWith(suffix)
            ? documentTitle.slice(0, -suffix.length)
            : documentTitle
    ).trim();

    return title === '' || title === appName ? 'previous page' : title;
}

/** Notes the page being left. The app calls it before each full GET visit. */
export function noteLeaving(page: CameFrom): void {
    lastLeft = isAppPath(page.href) ? page : null;
}

/** Forgets the page left. The browser's Back and Forward move without a visit, so no page counts as left. */
export function forgetLeaving(): void {
    lastLeft = null;
}

/** The page last left, for the hook. */
export function lastLeftPage(): CameFrom | null {
    return lastLeft;
}

function readEntries(store: Store): Entries {
    try {
        const value = JSON.parse(store.getItem(STORAGE_KEY) ?? '{}') as unknown;

        if (!value || typeof value !== 'object' || Array.isArray(value)) {
            return {};
        }

        const entries: Entries = {};

        for (const [base, entry] of Object.entries(value)) {
            const candidate = entry as Partial<Entry> | null;

            if (
                typeof candidate?.href === 'string' &&
                typeof candidate.label === 'string' &&
                typeof candidate.at === 'number' &&
                isAppPath(candidate.href)
            ) {
                entries[base] = {
                    href: candidate.href,
                    label: candidate.label,
                    at: candidate.at,
                };
            }
        }

        return entries;
    } catch {
        // A broken value counts as none.
        return {};
    }
}

/**
 * True when `left` is a record page whose own back arrow points inside `base`: staff came back up from a page this
 * record opened (a reservation's guest page), so the record keeps the page it was first opened from. Without this
 * the two pages would point at each other.
 */
function isReturn(entries: Entries, left: CameFrom, base: string): boolean {
    return Object.entries(entries).some(
        ([key, entry]) =>
            isInsideRecord(left.href, key) && isInsideRecord(entry.href, base),
    );
}

export type Resolved = {
    /** The back link to show. */
    cameFrom: CameFrom;
    /** A new page to keep for the record, or null when nothing changes. */
    save: CameFrom | null;
};

/**
 * The back link of the record at `base`. A page left from outside the record becomes its back link, to keep;
 * otherwise the kept one stays; with none (a link opened in a new tab) it is `fallback`. Reads only: `saveCameFrom`
 * keeps the new page.
 */
export function resolveCameFrom(
    store: Store | null,
    base: string,
    left: CameFrom | null,
    fallback: CameFrom,
): Resolved {
    if (!store) {
        return { cameFrom: fallback, save: null };
    }

    const entries = readEntries(store);

    if (
        left &&
        isAppPath(left.href) &&
        !isInsideRecord(left.href, base) &&
        !isReturn(entries, left, base)
    ) {
        return { cameFrom: left, save: left };
    }

    const kept = entries[pathOf(base)];

    return {
        cameFrom: kept ? { href: kept.href, label: kept.label } : fallback,
        save: null,
    };
}

/** Keeps `page` as the record's back link, dropping the oldest records past `MAX_ENTRIES`. */
export function saveCameFrom(
    store: Store,
    base: string,
    page: CameFrom,
    now: number = Date.now(),
): void {
    const entries = readEntries(store);
    entries[pathOf(base)] = { href: page.href, label: page.label, at: now };

    const kept = Object.fromEntries(
        Object.entries(entries)
            .sort(([, a], [, b]) => b.at - a.at)
            .slice(0, MAX_ENTRIES),
    );

    try {
        store.setItem(STORAGE_KEY, JSON.stringify(kept));
    } catch {
        // Storage full or blocked: the link still works for this visit.
    }
}
