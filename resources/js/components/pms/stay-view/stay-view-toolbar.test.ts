import { expect, test } from 'vite-plus/test';
import { WINDOW_ONLY } from './stay-view-toolbar';

test('a change of dates on the timeline reloads everything that depends on the dates', () => {
    expect([...WINDOW_ONLY.timeline].sort()).toEqual([
        'blocks',
        'dayUses',
        'facilities',
        'facilityCells',
        'rates',
        'rooms',
        'stays',
        'window',
    ]);
});
