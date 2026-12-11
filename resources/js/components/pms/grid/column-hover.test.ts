import { expect, test, vi } from 'vite-plus/test';
import { createColumnHover } from './column-hover';

test('the hovered date tells its listeners only when the date changes', () => {
    const hover = createColumnHover();
    const run = vi.fn();
    const stop = hover.subscribe(run);

    hover.set('2026-10-14');
    hover.set('2026-10-14');
    expect(hover.get()).toBe('2026-10-14');
    expect(run).toHaveBeenCalledTimes(1);

    hover.set(null);
    expect(run).toHaveBeenCalledTimes(2);

    stop();
    hover.set('2026-10-15');
    expect(run).toHaveBeenCalledTimes(2);
});
