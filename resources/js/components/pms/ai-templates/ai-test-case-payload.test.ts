import { expect, test } from 'vite-plus/test';
import {
    emptyTurn,
    toForm,
    toPayload,
    withPlace,
} from './ai-test-case-payload';

const saved = {
    id: 1,
    name: 'Discount',
    group: 'Handover',
    place: 'concierge-stay',
    teenAgeGroup: false,
    maxQuoteRooms: null,
    updatedAt: '2026-10-14T12:00:00+00:00',
    turns: [
        {
            message: 'Hi',
            judgeRule: null,
            mustUse: ['ReadMyStay', 'HandOver'],
            mustNotUse: [],
            saysOneOf: [],
            neverSays: ['10%'],
        },
    ],
};

test('a saved case goes back as it was, without the empty word row', () => {
    const form = toForm(saved);

    expect(form.turns[0].saysOneOf).toEqual([[]]);
    expect(toPayload(form, saved.updatedAt)).toEqual({
        updated_at: saved.updatedAt,
        name: 'Discount',
        group_name: 'Handover',
        place: 'concierge-stay',
        teen_age_group: false,
        max_quote_rooms: null,
        turns: [
            {
                message: 'Hi',
                judge_rule: '',
                must_use: ['ReadMyStay', 'HandOver'],
                must_not_use: [],
                says_one_of: [],
                never_says: ['10%'],
            },
        ],
    });
});

test('another place drops the tools it does not have', () => {
    const form = withPlace(
        { ...toForm(saved), turns: [...toForm(saved).turns, emptyTurn()] },
        {
            value: 'concierge-lobby',
            label: 'Lobby',
            tools: [{ value: 'HandOver', label: 'Hand over' }],
        },
    );

    expect(form.place).toBe('concierge-lobby');
    expect(form.turns.map((turn) => turn.mustUse)).toEqual([['HandOver'], []]);
});
