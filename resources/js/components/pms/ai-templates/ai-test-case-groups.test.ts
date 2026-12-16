import { expect, test } from 'vite-plus/test';
import { countResults, foldedAtFirst, groupCases } from './ai-test-case-groups';

type Result = App.Data.AiAssistant.AiTestResultData;

const result = (value: string, isOutdated = false): Result => ({
    isOutdated,
    badge: { value, label: value, tone: 'neutral' },
    isOpen: value === 'queued' || value === 'running',
    needsAttention: value === 'failed' || value === 'could-not-run',
    reason: null,
});
const row = (
    id: number,
    name: string,
    group: string,
    last: string | null = null,
    isOutdated = false,
) => ({
    id,
    name,
    group,
    place: 'Lobby',
    result: last === null ? null : result(last, isOutdated),
});
const cases = [
    row(1, 'Breakfast', 'Facts'),
    row(2, 'Baby', 'Children'),
    row(3, 'Parking', 'Facts'),
];

test('groups follow their first case and keep the case order', () => {
    expect(
        groupCases(cases, '').map((group) => [
            group.name,
            group.shown.map((shown) => shown.id),
        ]),
    ).toEqual([
        ['Facts', [1, 3]],
        ['Children', [2]],
    ]);
});

test('a search hides groups with no match and keeps the whole group for moves', () => {
    const [facts, ...others] = groupCases(cases, ' PARK ');

    expect(others).toEqual([]);
    expect(facts.shown.map((shown) => shown.id)).toEqual([3]);
    expect(facts.all).toHaveLength(2);
});

test('results are counted, and a case that could not run counts as failed', () => {
    expect(
        countResults([
            row(1, 'A', 'Facts', 'passed'),
            row(2, 'B', 'Facts', 'failed'),
            row(3, 'C', 'Facts', 'could-not-run'),
            row(4, 'D', 'Facts', 'running'),
            row(5, 'E', 'Facts'),
            row(6, 'F', 'Facts', 'passed', true),
            row(7, 'G', 'Facts', 'failed', true),
        ]),
    ).toEqual({
        passed: 1,
        failed: 2,
        outdated: 2,
        retry: 3,
        open: 1,
        notRun: 1,
    });
});

test('only a group where every case passed starts folded', () => {
    expect(
        foldedAtFirst([
            row(1, 'A', 'All passed', 'passed'),
            row(2, 'B', 'One failed', 'passed'),
            row(3, 'C', 'One failed', 'failed'),
            row(4, 'D', 'One new', 'passed'),
            row(5, 'E', 'One new'),
            row(6, 'F', 'Passed before', 'passed', true),
        ]),
    ).toEqual(['All passed', 'Passed before']);
});
