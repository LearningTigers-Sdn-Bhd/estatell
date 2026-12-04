import { expect, test } from 'vite-plus/test';
import {
    isRailPress,
    nightAuditItem,
    opensInPlace,
    railItemState,
} from './rail';

test('an open flyout marks its area, otherwise the current page area is marked', () => {
    expect(railItemState('settings', 'settings', 'front-desk')).toBe('open');
    expect(railItemState('front-desk', 'settings', 'front-desk')).toBe('idle');
    expect(railItemState('front-desk', null, 'front-desk')).toBe('current');
    expect(railItemState('finance', null, 'front-desk')).toBe('idle');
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

test('only a plain left click opens the page in this tab', () => {
    const click = {
        button: 0,
        altKey: false,
        ctrlKey: false,
        metaKey: false,
        shiftKey: false,
        defaultPrevented: false,
    };

    expect(opensInPlace(click)).toBe(true);
    expect(opensInPlace({ ...click, metaKey: true })).toBe(false);
    expect(opensInPlace({ ...click, ctrlKey: true })).toBe(false);
    expect(opensInPlace({ ...click, button: 1 })).toBe(false);
    expect(opensInPlace({ ...click, defaultPrevented: true })).toBe(false);
});

test('the rail finds Run Night Audit in any area, or nothing when the user may not run it', () => {
    const link = {
        title: 'Rate calendar',
        href: '/p/ES1/rates/calendar',
        icon: 'calendar-range',
        external: false,
        active: false,
        action: null,
        badge: null,
    };
    const audit = {
        ...link,
        title: 'Run Night Audit',
        href: '/p/ES1/night-audit',
        icon: 'moon',
        action: 'night-audit',
    };

    expect(
        nightAuditItem([
            { groups: [{ label: 'Overview', items: [link] }] },
            { groups: [{ label: 'Operations', items: [link, audit] }] },
        ]),
    ).toBe(audit);
    expect(
        nightAuditItem([{ groups: [{ label: 'Operations', items: [link] }] }]),
    ).toBeNull();
});
