import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { clickOrDoubleClick, DOUBLE_CLICK_MS } from './click-or-double-click';

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

test('a single click runs after the wait', () => {
    const clicks = clickOrDoubleClick();
    const open = vi.fn();

    clicks.click(open);
    vi.advanceTimersByTime(DOUBLE_CLICK_MS - 1);
    expect(open).not.toHaveBeenCalled();

    vi.advanceTimersByTime(1);
    expect(open).toHaveBeenCalledOnce();
});

test('a double click runs only its own action', () => {
    const clicks = clickOrDoubleClick();
    const open = vi.fn();
    const openReservation = vi.fn();

    clicks.click(open);
    clicks.click(open);
    clicks.doubleClick(openReservation);
    vi.advanceTimersByTime(DOUBLE_CLICK_MS);

    expect(openReservation).toHaveBeenCalledOnce();
    expect(open).not.toHaveBeenCalled();
});

test('cancel drops the waiting click', () => {
    const clicks = clickOrDoubleClick();
    const open = vi.fn();

    clicks.click(open);
    clicks.cancel();
    vi.advanceTimersByTime(DOUBLE_CLICK_MS);

    expect(open).not.toHaveBeenCalled();
});
