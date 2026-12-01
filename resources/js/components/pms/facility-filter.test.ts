import { expect, test } from 'vite-plus/test';
import {
    hiddenAfter,
    hiddenFromPicked,
    knownHidden,
    matchesSearch,
    pickedFromHidden,
} from './facility-filter';

const ids = [3, 5, 8];

test('hiding and showing change only the hidden ids, so a new activity shows', () => {
    expect(hiddenAfter(ids, [], [5], false)).toEqual([5]);
    expect(hiddenAfter(ids, [5], [8], false)).toEqual([5, 8]);
    expect(hiddenAfter(ids, [5, 8], [5], true)).toEqual([8]);
    expect(knownHidden([...ids, 9], [5])).toEqual([5]);
});

test('a change that would hide every activity is refused', () => {
    expect(hiddenAfter(ids, [5, 8], [3], false)).toBeNull();
    expect(hiddenAfter(ids, [], ids, false)).toBeNull();
});

test('ids that are no longer activities, or a list that hides all, hide nothing', () => {
    expect(knownHidden(ids, [5, 42])).toEqual([5]);
    expect(knownHidden(ids, [3, 5, 8])).toEqual([]);
});

test('search matches every word in any order, ignoring case', () => {
    expect(
        matchesSearch('Labuk Bay Proboscis Monkey Sanctuary', 'monkey labuk'),
    ).toBe(true);
    expect(matchesSearch('Night Walk', '  ')).toBe(true);
    expect(matchesSearch('Night Walk', 'safari')).toBe(false);
});

test('the report turns its picked ids into hidden ids and back, empty meaning all', () => {
    expect(hiddenFromPicked(ids, [])).toEqual([]);
    expect(hiddenFromPicked(ids, [5])).toEqual([3, 8]);
    expect(hiddenFromPicked(ids, [42])).toEqual([]);
    expect(pickedFromHidden(ids, [])).toEqual([]);
    expect(pickedFromHidden(ids, [3, 8])).toEqual([5]);
});
