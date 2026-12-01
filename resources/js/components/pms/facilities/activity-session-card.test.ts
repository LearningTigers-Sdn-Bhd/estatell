import { expect, test } from 'vite-plus/test';
import { sessionTone } from './activity-session-card';

const slot = (
    booked: number,
    capacity = 25,
    bookings = booked > 0 ? 1 : 0,
) => ({
    booked,
    bookings,
    capacity,
});

test('a session card takes the stay bar tone of how booked it is, and an empty one takes none', () => {
    expect(sessionTone(slot(0))).toBeNull();
    expect(sessionTone(slot(3))).toBe('info');
    expect(sessionTone(slot(25))).toBe('warning');
    expect(sessionTone(slot(27))).toBe('danger');
});
