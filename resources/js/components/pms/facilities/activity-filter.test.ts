import { expect, test } from 'vite-plus/test';
import { hiddenAfter, knownHidden, shownActivities } from './activity-filter';

const ids = ['3', '5', '8'];

test('the chips are every activity that is not hidden', () => {
    expect(shownActivities(ids, [])).toEqual(['3', '5', '8']);
    expect(shownActivities(ids, [5])).toEqual(['3', '8']);
});

test('removing a chip hides it, and a new activity is not hidden', () => {
    expect(hiddenAfter(ids, ['3', '8'])).toEqual([5]);
    expect(
        shownActivities([...ids, '9'], hiddenAfter(ids, ['3', '8'])),
    ).toEqual(['3', '8', '9']);
});

test('no chip left shows every activity', () => {
    expect(hiddenAfter(ids, [])).toEqual([]);
});

test('an id that is no longer an activity does not count as hidden', () => {
    expect(knownHidden(ids, [5, 42])).toEqual([5]);
});
