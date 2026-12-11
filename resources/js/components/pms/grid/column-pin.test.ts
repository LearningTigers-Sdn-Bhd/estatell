import { expect, test } from 'vite-plus/test';
import { nightScrollLeft, scrollLeftAfterPin } from './column-pin';

test('a date jump puts the night right after the names, or after the pin button when they scroll away', () => {
    expect(nightScrollLeft(3, 64, 224, true)).toBe(192);
    expect(nightScrollLeft(3, 64, 224, false)).toBe(384);
});

test('pinning and unpinning keep the same first night in view', () => {
    const pinned = nightScrollLeft(5, 88, 288, true);
    const unpinned = nightScrollLeft(5, 88, 288, false);

    expect(scrollLeftAfterPin(pinned, 288, false)).toBe(unpinned);
    expect(scrollLeftAfterPin(unpinned, 288, true)).toBe(pinned);
});

test('pinning near the start never scrolls before the first night', () => {
    expect(scrollLeftAfterPin(100, 288, true)).toBe(0);
});
