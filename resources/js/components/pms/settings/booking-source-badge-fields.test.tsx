import { renderToStaticMarkup } from 'react-dom/server';
import type { ComponentProps } from 'react';
import { expect, test } from 'vite-plus/test';
import { BookingSourceBadgeFields } from './booking-source-badge-fields';

const render = (
    overrides: Partial<ComponentProps<typeof BookingSourceBadgeFields>> = {},
) =>
    renderToStaticMarkup(
        <BookingSourceBadgeFields
            mode="letters"
            onModeChange={() => {}}
            icon="globe"
            onIconChange={() => {}}
            letters="B"
            onLettersChange={() => {}}
            color="blue"
            onColorChange={() => {}}
            icons={[]}
            colors={[]}
            channelLogo={null}
            plainMode="letters"
            logoInput={null}
            errors={{}}
            {...overrides}
        />,
    );

test('Channel logo is offered only for a source on a real channel', () => {
    expect(render()).not.toContain('Channel logo');
    expect(render({ channelLogo: { url: null } })).toContain('Channel logo');
});

test('the channel logo shows with a note that it updates', () => {
    const html = render({ mode: 'channel', channelLogo: { url: '/bdc.webp' } });

    expect(html).toContain('src="/bdc.webp"');
    expect(html).toContain('From Estatell. Updates automatically.');
    expect(html).not.toContain('No channel logo yet.');
});

test('without a channel logo the note names what shows instead', () => {
    const channelLogo = { url: null };

    expect(render({ mode: 'channel', channelLogo })).toContain(
        'No channel logo yet. The letter shows until one is added.',
    );
    expect(
        render({ mode: 'channel', channelLogo, plainMode: 'icon' }),
    ).toContain('No channel logo yet. The icon shows until one is added.');
});
