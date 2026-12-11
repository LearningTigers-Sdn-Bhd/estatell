import { expect, test } from 'vite-plus/test';
import { timelineSizes } from './timeline-sizes';

test('the desktop timeline keeps the size of the chosen layout', () => {
    expect(timelineSizes('default', 'desktop')).toMatchObject({
        density: 'default',
        labelWidth: 288,
        columnWidth: 88,
    });
    expect(timelineSizes('oneLine', 'desktop')).toMatchObject({
        density: 'oneLine',
        labelWidth: 224,
    });
});

test('phones and tablets always get Compact with a narrower label column', () => {
    expect(timelineSizes('default', 'tablet')).toMatchObject({
        density: 'oneLine',
        labelWidth: 160,
        columnWidth: 64,
    });
    expect(timelineSizes('oneLine', 'phone').labelWidth).toBe(112);
});

test('the group timeline keeps its own size on every screen', () => {
    expect(timelineSizes('compact', 'phone')).toEqual(
        timelineSizes('compact', 'desktop'),
    );
});
