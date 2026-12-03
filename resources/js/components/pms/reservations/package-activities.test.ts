import { expect, test } from 'vite-plus/test';
import { activitiesPayload, activityRows } from './package-activities';

type Option = App.Data.Reservations.PackageActivityOptionData;

const safari: Option = {
    id: 1,
    ratePlanId: 7,
    facilityId: 30,
    facilityName: 'River safari',
    dayOffset: 1,
    isDefaultSelected: true,
    sessionId: 5,
    perPerson: true,
    sessions: [
        { id: 4, startsAt: '06:00', endsAt: '08:00' },
        { id: 5, startsAt: '16:00', endsAt: '18:00' },
    ],
};

const kayak: Option = {
    ...safari,
    id: 2,
    facilityId: 31,
    facilityName: 'Kayak',
    dayOffset: 9,
    isDefaultSelected: false,
    sessionId: null,
    perPerson: false,
    sessions: [],
};

test('rows come from the plans on the lines and start from the package suggestion', () => {
    const rows = activityRows(
        [safari, kayak, { ...safari, id: 3, ratePlanId: 8 }],
        [{ rate_plan_id: '7' }, { rate_plan_id: '7' }],
        '2026-10-20',
        '2026-10-22',
        3,
        {},
    );

    expect(rows.map((row) => row.option.id)).toEqual([1, 2]);
    expect(rows[0]).toMatchObject({
        ticked: true,
        booking_date: '2026-10-21',
        session_id: '5',
        starts_at: '16:00',
        ends_at: '18:00',
        quantity: '3',
    });
    expect(rows[1]).toMatchObject({
        ticked: false,
        booking_date: '2026-10-22',
        session_id: '',
        quantity: '1',
    });
});

test('a choice staff made replaces the suggestion, and only ticked rows are sent', () => {
    const rows = activityRows(
        [safari, kayak],
        [{ rate_plan_id: '7' }],
        '2026-10-20',
        '2026-10-22',
        2,
        {
            '1': {
                ticked: false,
                booking_date: '2026-10-21',
                session_id: '4',
                starts_at: '06:00',
                ends_at: '08:00',
                quantity: '2',
            },
            '2': {
                ticked: true,
                booking_date: '2026-10-20',
                session_id: '',
                starts_at: '09:00',
                ends_at: '10:00',
                quantity: '1',
            },
        },
    );

    expect(activitiesPayload(rows)).toEqual([
        {
            facility_id: 31,
            booking_date: '2026-10-20',
            starts_at: '09:00',
            ends_at: '10:00',
            quantity: '1',
        },
    ]);
});
