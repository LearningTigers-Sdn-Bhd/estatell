import { expect, test } from 'vite-plus/test';
import { estimateSavings } from './use-savings-estimate';

test('the share moved to direct keeps 18 to 25% of it in OTA commission', () => {
    expect(estimateSavings(100_000, 20)).toEqual({
        moved: 20_000,
        saveLow: 3_600,
        saveHigh: 5_000,
    });
});

test('the estimate follows both sliders', () => {
    expect(estimateSavings(500_000, 50)).toEqual({
        moved: 250_000,
        saveLow: 45_000,
        saveHigh: 62_500,
    });
    expect(estimateSavings(10_000, 5).moved).toBe(500);
});
