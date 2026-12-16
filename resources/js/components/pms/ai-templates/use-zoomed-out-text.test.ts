import { expect, test } from 'vite-plus/test';
import { zoomedOutText } from '@/components/pms/ai-templates/use-zoomed-out-text';

test('a zoomed-out name stays about 12 px on screen, until it no longer fits its block', () => {
    expect(zoomedOutText(1)).toBeNull();
    expect(zoomedOutText(0.7)).toBeNull();
    expect(zoomedOutText(0.5)).toBe(24);
    expect(zoomedOutText(0.2)).toBe(28);
});
