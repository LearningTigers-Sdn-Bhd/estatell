import { expect, test } from 'vite-plus/test';
import { isRailPress, onePageHref, railItemState } from './rail';

const item = (
    overrides: Partial<App.Data.Navigation.NavItemData> = {},
): App.Data.Navigation.NavItemData => ({
    title: 'Activity log',
    href: '/p/ES1/reports/activity-log',
    icon: 'activity',
    external: false,
    active: false,
    action: null,
    badge: null,
    ...overrides,
});

test('an open flyout marks its area, otherwise the current page area is marked', () => {
    expect(railItemState('settings', 'settings', 'front-desk')).toBe('open');
    expect(railItemState('front-desk', 'settings', 'front-desk')).toBe('idle');
    expect(railItemState('front-desk', null, 'front-desk')).toBe('current');
    expect(railItemState('finance', null, 'front-desk')).toBe('idle');
});

test('only an area with a single in-shell page opens it straight away', () => {
    expect(
        onePageHref({ groups: [{ label: 'Activity log', items: [item()] }] }),
    ).toBe('/p/ES1/reports/activity-log');
    expect(
        onePageHref({
            groups: [{ label: 'Live', items: [item({ external: true })] }],
        }),
    ).toBeNull();
    expect(
        onePageHref({
            groups: [
                { label: 'Ops', items: [item({ action: 'night-audit' })] },
            ],
        }),
    ).toBeNull();
    expect(
        onePageHref({
            groups: [
                { label: 'Rooms', items: [item({ title: 'Room types' })] },
                { label: 'Rates', items: [item({ title: 'Rate plans' })] },
            ],
        }),
    ).toBeNull();
});

test('a press on the rail is left to the rail, any other outside press closes the flyout', () => {
    const inside = {};
    const rail = { contains: (target: Node | null) => target === inside };

    expect(isRailPress('outside-press', inside as EventTarget, rail)).toBe(
        true,
    );
    expect(isRailPress('outside-press', {} as EventTarget, rail)).toBe(false);
    expect(isRailPress('escape-key', inside as EventTarget, rail)).toBe(false);
    expect(isRailPress('outside-press', inside as EventTarget, null)).toBe(
        false,
    );
});
