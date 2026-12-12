import { expect, test } from 'vite-plus/test';
import {
    forgetLeaving,
    isAppPath,
    isInsideRecord,
    lastLeftPage,
    MAX_ENTRIES,
    noteLeaving,
    pageTitle,
    resolveCameFrom,
    saveCameFrom,
} from './came-from';
import type { CameFrom } from './came-from';

function memoryStore(): Pick<Storage, 'getItem' | 'setItem'> {
    const items = new Map<string, string>();

    return {
        getItem: (key) => items.get(key) ?? null,
        setItem: (key, value) => {
            items.set(key, value);
        },
    };
}

type MemoryStore = ReturnType<typeof memoryStore>;

/** Opens the record like the hook does: works out the link, then keeps a new page. */
function open(
    store: MemoryStore,
    base: string,
    left: CameFrom | null,
    fallback: CameFrom,
): CameFrom {
    const { cameFrom, save } = resolveCameFrom(store, base, left, fallback);

    if (save) {
        saveCameFrom(store, base, save);
    }

    return cameFrom;
}

const reservation = '/p/SB/reservations/12';
const list = { href: '/p/SB/reservations', label: 'Reservations' };
const timeline = {
    href: '/p/SB/front-desk/timeline?from=2026-12-01&groups[]=3',
    label: 'Timeline View',
};

test('a record owns its tabs and pages, not records that share the start of its id', () => {
    expect(isInsideRecord('/p/SB/reservations/12', reservation)).toBe(true);
    expect(isInsideRecord('/p/SB/reservations/12/folio?x=1', reservation)).toBe(
        true,
    );
    expect(isInsideRecord('/p/SB/reservations/123', reservation)).toBe(false);
    expect(isInsideRecord('/p/SB/reservations', reservation)).toBe(false);
});

test('only paths in this app count, never another site', () => {
    expect(isAppPath('/p/SB/reservations')).toBe(true);
    expect(isAppPath('//evil.example/x')).toBe(false);
    expect(isAppPath('/\\evil.example/x')).toBe(false);
    expect(isAppPath('https://evil.example/x')).toBe(false);

    const store = memoryStore();
    expect(
        open(
            store,
            reservation,
            { href: '//evil.example/x', label: 'x' },
            list,
        ),
    ).toEqual(list);

    store.setItem(
        'came-from',
        JSON.stringify({
            [reservation]: { href: '//evil.example/x', label: 'x', at: 1 },
        }),
    );
    expect(open(store, reservation, null, list)).toEqual(list);
});

test('the page title drops the app name, and a page with no title is the previous page', () => {
    expect(pageTitle('Timeline View - Estatell', 'Estatell')).toBe(
        'Timeline View',
    );
    expect(pageTitle('', 'Estatell')).toBe('previous page');
    expect(pageTitle('Estatell', 'Estatell')).toBe('previous page');
});

test('the page the record was opened from stays through its tabs and reloads', () => {
    const store = memoryStore();

    expect(open(store, reservation, timeline, list)).toEqual(timeline);

    const guestsTab = { href: `${reservation}/guests`, label: 'R-1' };
    expect(open(store, reservation, guestsTab, list)).toEqual(timeline);
    expect(open(store, reservation, null, list)).toEqual(timeline);
});

test('working out the link does not write; only saving keeps it', () => {
    const store = memoryStore();
    const resolved = resolveCameFrom(store, reservation, timeline, list);

    expect(resolved).toEqual({ cameFrom: timeline, save: timeline });
    expect(store.getItem('came-from')).toBeNull();
});

test('a record opened with no page before it goes back to its list', () => {
    expect(open(memoryStore(), reservation, null, list)).toEqual(list);
    expect(resolveCameFrom(null, reservation, timeline, list).cameFrom).toEqual(
        list,
    );
});

test('Back and Forward in the browser leave no page to keep', () => {
    noteLeaving(timeline);
    expect(lastLeftPage()).toEqual(timeline);

    forgetLeaving();
    expect(lastLeftPage()).toBeNull();
});

test('coming back from a page the record opened keeps the first page', () => {
    const store = memoryStore();
    const guest = '/p/SB/guests/7';
    const reservationPage = { href: `${reservation}/guests`, label: 'R-1' };

    open(store, reservation, timeline, list);
    expect(
        open(store, guest, reservationPage, {
            href: '/p/SB/guests',
            label: 'Guests',
        }),
    ).toEqual(reservationPage);

    expect(
        open(store, reservation, { href: guest, label: 'Aina' }, list),
    ).toEqual(timeline);
});

test('another record opened from a page keeps that page', () => {
    const guestPage = { href: '/p/SB/guests/7/stays', label: 'Aina' };

    expect(
        open(memoryStore(), '/p/SB/reservations/40', guestPage, list),
    ).toEqual(guestPage);
});

test('only the newest records are kept', () => {
    const store = memoryStore();

    for (let id = 1; id <= MAX_ENTRIES + 5; id++) {
        saveCameFrom(store, `/p/SB/reservations/${id}`, timeline, id);
    }

    const kept = Object.keys(
        JSON.parse(store.getItem('came-from') ?? '{}') as object,
    );
    expect(kept).toHaveLength(MAX_ENTRIES);
    expect(kept).not.toContain('/p/SB/reservations/1');
    expect(kept).toContain(`/p/SB/reservations/${MAX_ENTRIES + 5}`);
});
