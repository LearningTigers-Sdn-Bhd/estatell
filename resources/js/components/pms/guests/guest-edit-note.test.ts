import { expect, test } from 'vite-plus/test';
import {
    guestDocumentText,
    guestEditText,
    guestPageText,
} from './guest-edit-note';

const lodges = ['Tanini Sepilok', 'Tanini Kinabatangan'];

test('a changed detail says whose profile is updated', () => {
    expect(guestEditText('Anna Weber', 'Anna Weber ')).toBe(
        "Saving will update Anna Weber's profile.",
    );
    expect(guestEditText('Anna Weber', '')).toBe(
        "Saving will update Anna Weber's profile.",
    );
});

test('a linked guest names every property that changes', () => {
    expect(guestEditText('Anna Weber', 'Anna Weber', lodges)).toBe(
        'Saving will update Anna Weber at Tanini Sepilok and Tanini Kinabatangan.',
    );
    expect(guestEditText('Anna Weber', 'Ben Low', lodges)).toBe(
        'Saving will rename Anna Weber to Ben Low at Tanini Sepilok and Tanini Kinabatangan. For another person, use Change guest.',
    );
    expect(guestPageText('Anna Weber', lodges)).toBe(
        'Saving will update Anna Weber at Tanini Sepilok and Tanini Kinabatangan. Tags, notes, VIP and blacklist change at Tanini Sepilok only.',
    );
    expect(guestDocumentText('Anna Weber', lodges)).toBe(
        "Saving will update Anna Weber's ID at Tanini Sepilok and Tanini Kinabatangan. Scans change at Tanini Sepilok only.",
    );
});

test('a changed name says who is renamed, and how to pick another person where that is possible', () => {
    expect(guestEditText('Anna Weber', 'Ben Low')).toBe(
        'Saving will rename Anna Weber to Ben Low. For another person, use Change guest.',
    );
    expect(guestEditText('Anna Weber', 'Ana Weber', [], false)).toBe(
        'Saving will rename Anna Weber to Ana Weber.',
    );
});
