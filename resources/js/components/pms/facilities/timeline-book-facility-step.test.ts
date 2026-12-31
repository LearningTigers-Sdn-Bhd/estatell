import { expect, test } from 'vite-plus/test';
import {
    forStepReady,
    offersTours,
    startSession,
    toursOn,
} from './timeline-book-facility-step';

test('Next needs a picked reservation, or a picked event', () => {
    expect(forStepReady('reservation', null, '')).toBe(false);
    expect(forStepReady('reservation', 12, '')).toBe(true);
    expect(forStepReady('event', 12, '')).toBe(false);
    expect(forStepReady('event', null, '7')).toBe(true);
});

test('Next on a walk-in needs a name', () => {
    expect(forStepReady('walk-in', 12, '7')).toBe(false);
    expect(forStepReady('walk-in', null, '', '   ')).toBe(false);
    expect(forStepReady('walk-in', null, '', 'Tan Mei Ling')).toBe(true);
});

test('Day tour is offered on a facility with a tour, or on any when none was asked for', () => {
    expect(offersTours([3, 5], 5)).toBe(true);
    expect(offersTours([3, 5], 4)).toBe(false);
    expect(offersTours([3], null)).toBe(true);
    expect(offersTours([], null)).toBe(false);
});

test('only the tours of the facility asked for are offered', () => {
    const tours = [
        { id: 1, facilityId: 3 },
        { id: 2, facilityId: 5 },
    ];

    expect(toursOn(tours, 5)).toEqual([{ id: 2, facilityId: 5 }]);
    expect(toursOn(tours, null)).toEqual(tours);
});

test('a tour starts on the session asked for, else on its first', () => {
    const morning = { startsAt: '09:00', endsAt: '13:00' };
    const afternoon = { startsAt: '14:00', endsAt: '18:00' };

    expect(startSession([morning, afternoon], afternoon)).toBe(afternoon);
    expect(
        startSession([morning], { startsAt: '09:00', endsAt: '12:00' }),
    ).toBe(morning);
    expect(startSession([morning, afternoon])).toBe(morning);
    expect(startSession([], morning)).toBeUndefined();
});
