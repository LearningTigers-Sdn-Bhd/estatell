import { expect, test } from 'vite-plus/test';
import {
    activityCards,
    activityRows,
    dayCount,
    dayHint,
    toggleDay,
} from './activity-days';

const saved = (
    id: number,
    facilityId: number,
    dayOffset: number,
    sessionId: number | null = null,
    ticked = true,
): App.Data.Rates.RatePlanActivityData =>
    ({
        id,
        facilityId,
        facilitySessionId: sessionId,
        dayOffset,
        isDefaultSelected: ticked,
    }) as App.Data.Rates.RatePlanActivityData;

test('rows of one activity on several days become one card with a session per day', () => {
    const cards = activityCards([
        saved(1, 7, 0, 70),
        saved(2, 8, 0),
        saved(3, 7, 2, 71, false),
    ]);

    expect(cards.map((card) => card.facility_id)).toEqual(['7', '8']);
    expect(cards[0].days).toEqual([
        {
            id: 1,
            dayOffset: 0,
            facility_session_id: '70',
            is_default_selected: true,
        },
        {
            id: 3,
            dayOffset: 2,
            facility_session_id: '71',
            is_default_selected: false,
        },
    ]);
});

test('an activity twice on one day keeps both rows on two cards', () => {
    const cards = activityCards([saved(1, 7, 1, 70), saved(2, 7, 1, 71)]);

    expect(cards).toHaveLength(2);
    expect(activityRows(cards).map((row) => row.id)).toEqual([1, 2]);
});

test('cards save back as one row per day, card by card, earliest day first', () => {
    const cards = activityCards([
        saved(1, 7, 2),
        saved(2, 8, 0),
        saved(3, 7, 0),
    ]);

    expect(
        activityRows(cards).map((row) => [row.facility_id, row.day_offset]),
    ).toEqual([
        ['7', 0],
        ['7', 2],
        ['8', 0],
    ]);
});

test('a picked day copies the nearest earlier day, and picking it again removes it', () => {
    const [card] = activityCards([saved(1, 7, 1, 71, false)]);
    const picked = toggleDay(card, 3);

    expect(picked.days[1]).toEqual({
        id: null,
        dayOffset: 3,
        facility_session_id: '71',
        is_default_selected: false,
    });
    expect(toggleDay(picked, 3).days).toEqual(card.days);
});

test('the chips run from arrival to departure, and never hide a saved day', () => {
    const cards = activityCards([saved(1, 7, 6)]);

    expect(dayCount(4, [])).toBe(5);
    expect(dayCount(4, cards)).toBe(7);
    expect(dayCount(null, [])).toBe(7);
    expect([0, 1, 4].map((day) => dayHint(day, 4))).toEqual(['Arr', '', 'Dep']);
});
