import { usePage } from '@inertiajs/react';
import { createElement } from 'react';
import type { ComponentProps } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { StaffWorkspaceHeader } from './staff-workspace-header';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        ...props
    }: Omit<ComponentProps<'a'>, 'href'> & { href: string }) =>
        createElement('a', { href, ...props }),
    usePage: vi.fn(),
}));

function render(breadcrumbs: { title: string; href: string }[]): string {
    vi.mocked(usePage).mockReturnValue({
        props: {
            navigation: {
                active: 'settings',
                contexts: [
                    { key: 'front-desk', label: 'Front desk', groups: [] },
                    { key: 'settings', label: 'Settings', groups: [] },
                ],
            },
        },
    } as unknown as ReturnType<typeof usePage>);

    return renderToStaticMarkup(
        <StaffWorkspaceHeader breadcrumbs={breadcrumbs} />,
    );
}

test('the first crumb is the active area as plain text, before the page crumbs', () => {
    const html = render([
        { title: 'Door locks', href: '/p/ES1/settings/door-locks' },
        { title: 'Access log', href: '/p/ES1/settings/door-locks/log' },
    ]);

    expect(html).toMatch(/<li[^>]*>Settings<\/li>/);
    expect(html).not.toContain('Front desk');
    expect(html.indexOf('Settings')).toBeLessThan(html.indexOf('Door locks'));
    expect(html).toContain('href="/p/ES1/settings/door-locks"');
});

test('a page without crumbs shows the area as the current page', () => {
    expect(render([])).toMatch(/aria-current="page"[^>]*>Settings</);
});
