import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { ChannelMixCard } from './channel-mix-card';

type Mix = App.Data.Dashboard.PerformanceChannelMixData;

const mix = (logoUrl: string | null) =>
    ({
        nights: 3,
        byType: [],
        bySource: [
            {
                key: '1',
                name: 'Agoda',
                type: 'ota',
                badge: {
                    name: 'Agoda',
                    type: 'ota',
                    icon: null,
                    letters: 'A',
                    color: 'red',
                    logoUrl,
                },
                nights: 3,
                share: 100,
                amount: '300.00',
                companies: [],
            },
        ],
    }) as unknown as Mix;

const render = (logoUrl: string | null) =>
    renderToStaticMarkup(
        <ChannelMixCard view="source" mix={mix(logoUrl)} currency={null} />,
    );

test('a source with a logo still shows the color of its slice', () => {
    const html = render('/logo.webp');

    expect(html).toContain('src="/logo.webp"');
    expect(html).toContain('size-3 shrink-0 rounded-sm bg-swatch-red');
});

test('without logos the badge alone shows the color', () => {
    const html = render(null);

    expect(html).toContain('bg-swatch-red');
    expect(html).not.toContain('size-3 shrink-0 rounded-sm');
});
