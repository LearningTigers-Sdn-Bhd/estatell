import { expect, test } from 'vite-plus/test';
import {
    guestAddText,
    guestDocumentText,
    guestEditText,
    guestPageText,
    noteSharedWith,
    guestRenamed,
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
        'Saving will update Anna Weber at Tanini Sepilok and Tanini Kinabatangan. Tags and blacklist change at Tanini Sepilok only.',
    );
    expect(guestDocumentText('Anna Weber', lodges)).toBe(
        "Saving will update Anna Weber's ID at Tanini Sepilok and Tanini Kinabatangan. Scans change at Tanini Sepilok only.",
    );
});

test('a shared note names one property and counts more', () => {
    expect(noteSharedWith(['Tanini Kinabatangan'], 'other ')).toBe(
        'Tanini Kinabatangan',
    );
    expect(noteSharedWith(lodges)).toBe('2 properties');
    expect(noteSharedWith(lodges, 'other ')).toBe('2 other properties');
});

test('a changed name says who is renamed, and how to pick another person where that is possible', () => {
    expect(guestEditText('Anna Weber', 'Ben Low')).toBe(
        'Saving will rename Anna Weber to Ben Low. For another person, use Change guest.',
    );
    expect(guestEditText('Anna Weber', 'Ana Weber', [], false)).toBe(
        'Saving will rename Anna Weber to Ana Weber.',
    );
});

test('a guest of another property says that it is added here, and where changed details go', () => {
    expect(guestAddText('Anna Weber', lodges[0])).toBe(
        'Saving will add Anna Weber to Tanini Sepilok.',
    );
    expect(
        guestAddText('Anna Weber', lodges[0], ['Tanini Danum', lodges[1]]),
    ).toBe(
        'Saving will add Anna Weber to Tanini Sepilok and update the details at Tanini Danum and Tanini Kinabatangan.',
    );
});

test('only another name counts as a rename', () => {
    expect(guestRenamed('Anna Weber', ' Anna Weber ')).toBe(false);
    expect(guestRenamed('Anna Weber', '')).toBe(false);
    expect(guestRenamed('Anna Weber', 'Ben Low')).toBe(true);
});
