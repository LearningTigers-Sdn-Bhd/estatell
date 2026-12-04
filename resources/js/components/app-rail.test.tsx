import { usePage } from '@inertiajs/react';
import { createElement } from 'react';
import type { ComponentProps } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { AppRail } from './app-rail';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        prefetch: _prefetch,
        href,
        ...props
    }: Omit<ComponentProps<'a'>, 'href'> & {
        prefetch?: boolean;
        href: string | { url: string };
    }) =>
        createElement('a', {
            href: typeof href === 'string' ? href : href.url,
            ...props,
        }),
    usePage: vi.fn(),
}));

vi.mock('@/components/business-date-indicator', () => ({
    RailBusinessDate: () => createElement('span', null, '14 Oct'),
}));

vi.mock('@/components/pms/night-audit/night-audit-sheet', () => ({
    NightAuditSheet: () => null,
}));

vi.mock('@/routes', () => ({
    dashboard: () => ({ url: '/p/ES1/dashboard', method: 'get' }),
}));

vi.mock('@/routes/group', () => ({
    dashboard: {
        url: ({ propertyGroup }: { propertyGroup: number }) =>
            `/g/${propertyGroup}/dashboard`,
    },
}));

const item = (title: string, href: string) => ({
    title,
    href,
    icon: 'tag',
    external: false,
    active: false,
    action: null,
    badge: null,
});

function render(groupSwitcher: { id: number; name: string }[] = []): string {
    vi.mocked(usePage).mockReturnValue({
        props: {
            groupSwitcher,
            navigation: {
                active: 'front-desk',
                contexts: [
                    {
                        key: 'front-desk',
                        label: 'Front desk',
                        icon: 'concierge-bell',
                        href: '/p/ES1/dashboard',
                        groups: [
                            {
                                label: 'Overview',
                                items: [
                                    item('Dashboard', '/p/ES1/dashboard'),
                                    item('Timeline View', '/p/ES1/timeline'),
                                ],
                            },
                        ],
                    },
                    {
                        key: 'activity-log',
                        label: 'Activity log',
                        icon: 'activity',
                        href: '/p/ES1/reports/activity-log',
                        groups: [
                            {
                                label: 'Activity log',
                                items: [
                                    item(
                                        'Activity log',
                                        '/p/ES1/reports/activity-log',
                                    ),
                                ],
                            },
                        ],
                    },
                ],
            },
        },
    } as unknown as ReturnType<typeof usePage>);

    return renderToStaticMarkup(<AppRail />);
}

test('the rail lists each area, marks the current one and opens a one-page area straight away', () => {
    const html = render();

    expect(html).toContain('aria-label="Areas"');
    expect(html).toContain('href="/p/ES1/dashboard" aria-label="Dashboard"');
    expect(html).toMatch(
        /<button[^>]*data-state="current"[^>]*aria-haspopup="dialog"[^>]*>.*?Front desk<\/span>/,
    );
    expect(html).toMatch(
        /<a href="\/p\/ES1\/reports\/activity-log"[^>]*data-state="idle"[^>]*>.*?Activity log<\/span>/,
    );
    expect(html).toContain('14 Oct');
    expect(html).not.toContain('All properties');
});

test('group users get All properties: a link for one group, a menu for several', () => {
    expect(render([{ id: 7, name: 'Pulau group' }])).toMatch(
        /<a href="\/g\/7\/dashboard"[^>]*>.*?All properties<\/span>/,
    );
    expect(
        render([
            { id: 7, name: 'Pulau group' },
            { id: 8, name: 'Sabah group' },
        ]),
    ).toMatch(/<button[^>]*>.*?All properties<\/span>/);
});
