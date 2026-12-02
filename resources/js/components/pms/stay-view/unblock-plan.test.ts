import { expect, test } from 'vite-plus/test';
import {
    blocksInBox,
    bulkUnblockPlan,
    nightsIn,
    nightsLeft,
    nightsRange,
    unblockNights,
    unblockPlan,
    unblockSpan,
} from './unblock-plan';

type Block = App.Data.StayView.BlockData;
type Room = App.Data.StayView.RoomRowData;

const today = '2026-10-27';
const block = (over: Partial<Block>): Block =>
    ({
        id: 1,
        roomId: 203,
        bedId: null,
        firstNight: '2026-10-26',
        lastNight: '2026-10-30',
        ...over,
    }) as Block;
const started = block({});
const upcoming = block({ firstNight: '2026-10-28', lastNight: '2026-10-30' });
const dates = [
    '2026-10-25',
    '2026-10-26',
    '2026-10-27',
    '2026-10-28',
    '2026-10-29',
    '2026-10-30',
];

test('the nights to unblock start today or at a later first night', () => {
    expect(unblockSpan(started, today)).toEqual({
        firstNight: '2026-10-27',
        lastNight: '2026-10-30',
    });
    expect(unblockSpan(upcoming, today)).toEqual({
        firstNight: '2026-10-28',
        lastNight: '2026-10-30',
    });
    expect(unblockSpan(block({ lastNight: '2026-10-26' }), today)).toBeNull();
});

test('a drag stays inside the block and does not reach the past', () => {
    expect(
        unblockNights({
            block: started,
            today,
            from: '2026-10-29',
            to: '2026-10-26',
            dates,
        }),
    ).toEqual({ firstNight: '2026-10-27', lastNight: '2026-10-29' });
});

test('a drag to the window edge takes the rest of the block', () => {
    const long = block({ lastNight: '2026-11-05' });

    expect(
        unblockNights({
            block: long,
            today,
            from: '2026-10-29',
            to: '2026-10-30',
            dates,
        }),
    ).toEqual({ firstNight: '2026-10-29', lastNight: '2026-11-05' });
});

test('each pick of one block has its own way to save', () => {
    expect(
        unblockPlan(
            upcoming,
            { firstNight: '2026-10-28', lastNight: '2026-10-30' },
            today,
        ),
    ).toEqual({ kind: 'cancel' });
    expect(
        unblockPlan(
            started,
            { firstNight: '2026-10-27', lastNight: '2026-10-30' },
            today,
        ),
    ).toEqual({ kind: 'end' });
    expect(
        unblockPlan(
            started,
            { firstNight: '2026-10-29', lastNight: '2026-10-30' },
            today,
        ),
    ).toEqual({ kind: 'end-earlier', endsOn: '2026-10-28' });
    expect(
        unblockPlan(
            upcoming,
            { firstNight: '2026-10-29', lastNight: '2026-10-30' },
            today,
        ),
    ).toEqual({ kind: 'end-earlier', endsOn: '2026-10-28' });
    expect(
        unblockPlan(
            upcoming,
            { firstNight: '2026-10-28', lastNight: '2026-10-28' },
            today,
        ),
    ).toEqual({ kind: 'start-later', startsOn: '2026-10-29' });
});

test('nights in the middle, or the past start of a begun block, are the middle', () => {
    expect(
        unblockPlan(
            started,
            { firstNight: '2026-10-28', lastNight: '2026-10-29' },
            today,
        ),
    ).toEqual({ kind: 'middle' });
    expect(
        unblockPlan(
            started,
            { firstNight: '2026-10-27', lastNight: '2026-10-28' },
            today,
        ),
    ).toEqual({ kind: 'middle' });
});

test('a box takes each open block on its rows once', () => {
    const rooms = [
        { key: 'room-1', roomId: 1, bedId: null },
        { key: 'bed-10', roomId: 2, bedId: 10 },
        { key: 'bed-11', roomId: 2, bedId: 11 },
    ] as Room[];
    const dorm = block({ id: 2, roomId: 2 });
    const other = block({ id: 3, roomId: 1, firstNight: '2026-11-10' });
    const gone = block({ id: 4, roomId: 1, lastNight: '2026-10-26' });

    expect(
        blocksInBox({
            blocks: [dorm, other, gone],
            rooms,
            rowKeys: ['room-1', 'bed-10', 'bed-11'],
            span: { firstNight: '2026-10-26', lastNight: '2026-10-30' },
            today,
        }).map((found) => found.id),
    ).toEqual([2]);
});

test('several blocks end when begun and are cancelled when not', () => {
    expect(bulkUnblockPlan([started, upcoming], today)).toEqual({
        end: [started],
        cancel: [upcoming],
    });
});

test('nights read in en-GB with both ends included', () => {
    expect(
        nightsRange({ firstNight: '2026-12-07', lastNight: '2026-12-11' }),
    ).toBe('7 – 11 Dec');
    expect(
        nightsRange({ firstNight: '2026-11-30', lastNight: '2026-12-02' }),
    ).toBe('30 Nov – 2 Dec');
    expect(
        nightsRange({ firstNight: '2026-12-07', lastNight: '2026-12-07' }),
    ).toBe('7 Dec');
    expect(
        nightsRange(
            { firstNight: '2026-12-07', lastNight: '2026-12-10' },
            true,
        ),
    ).toBe('Mon 7 – Thu 10 Dec');
    expect(
        nightsIn({ firstNight: '2026-12-07', lastNight: '2026-12-11' }),
    ).toBe(5);
});

test('the nights left follow the plan', () => {
    expect(
        nightsLeft(
            upcoming,
            { kind: 'start-later', startsOn: '2026-10-29' },
            today,
        ),
    ).toEqual({ firstNight: '2026-10-29', lastNight: '2026-10-30' });
    expect(
        nightsLeft(
            started,
            { kind: 'end-earlier', endsOn: '2026-10-28' },
            today,
        ),
    ).toEqual({ firstNight: '2026-10-26', lastNight: '2026-10-28' });
    expect(nightsLeft(started, { kind: 'end' }, today)).toEqual({
        firstNight: '2026-10-26',
        lastNight: '2026-10-26',
    });
    expect(
        nightsLeft(block({ firstNight: today }), { kind: 'end' }, today),
    ).toBeNull();
    expect(nightsLeft(upcoming, { kind: 'cancel' }, today)).toBeNull();
});
