import { expect, test } from 'vite-plus/test';
import { nextHiding } from './toolbar-hiding';
import type { HidingState, ScrollPosition } from './toolbar-hiding';

const TOOLBAR = 64;
const START: HidingState = {
    top: 0,
    left: 0,
    height: 600,
    contentHeight: 2000,
    hidden: false,
    turn: 0,
};

function scroll(state: HidingState, ...steps: Partial<ScrollPosition>[]) {
    return steps.reduce<HidingState>(
        (now, step) => nextHiding(now, { ...now, ...step }, TOOLBAR),
        state,
    );
}

const HIDDEN = scroll(START, { top: 60 }, { top: 400 });

test('a scroll down hides the toolbar and a slight scroll up shows it', () => {
    expect(scroll(START, { top: 30 }).hidden).toBe(false);
    expect(HIDDEN.hidden).toBe(true);
    expect(scroll(HIDDEN, { top: 395 }).hidden).toBe(true);
    expect(scroll(HIDDEN, { top: 395 }, { top: 386 }).hidden).toBe(false);
});

test('after it comes back, only a new scroll down hides it', () => {
    const shown = scroll(HIDDEN, { top: 380 });

    expect(scroll(shown, { top: 410 }).hidden).toBe(false);
    expect(scroll(shown, { top: 430 }).hidden).toBe(true);
});

test('a scroll that is mostly sideways changes nothing', () => {
    const drift = Array.from({ length: 10 }, (_, step) => ({
        top: 10 + step * 10,
        left: step * 40 + 40,
    }));

    expect(scroll(START, ...drift).hidden).toBe(false);
});

test('rows that move because the box changed height do not bring it back', () => {
    const end = scroll(HIDDEN, { top: 1400 });

    expect(scroll(end, { top: 1336, height: 664 }).hidden).toBe(true);
});

test('the first rows always show the toolbar', () => {
    expect(scroll(HIDDEN, { top: 0, height: 664 }).hidden).toBe(false);
});

test('a grid that could not scroll without the toolbar keeps it', () => {
    const short = { ...START, contentHeight: 680 };

    expect(scroll(short, { top: 80 }).hidden).toBe(false);
});

test('the shortest grid that hides the toolbar can still bring it back', () => {
    const hidden = scroll({ ...START, contentHeight: 686 }, { top: 86 });
    const settled = scroll(hidden, { top: 22, height: 664 });

    expect(settled.hidden).toBe(true);
    expect(scroll(settled, { top: 9 }).hidden).toBe(false);
});
