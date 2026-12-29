import { expect, test } from 'vite-plus/test';
import { guestEditText } from './guest-edit-note';

test('a changed detail says whose profile is updated', () => {
    expect(guestEditText('Anna Weber', 'Anna Weber ')).toBe(
        "Saving will update Anna Weber's profile.",
    );
    expect(guestEditText('Anna Weber', '')).toBe(
        "Saving will update Anna Weber's profile.",
    );
});

test('a changed name says who is renamed, and how to pick another person where that is possible', () => {
    expect(guestEditText('Anna Weber', 'Ben Low')).toBe(
        'Saving will rename Anna Weber to Ben Low. For another person, use Change guest.',
    );
    expect(guestEditText('Anna Weber', 'Ana Weber', false)).toBe(
        'Saving will rename Anna Weber to Ana Weber.',
    );
});
