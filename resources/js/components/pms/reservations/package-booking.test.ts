import { expect, test } from 'vite-plus/test';
import {
    dateNotes,
    legDates,
    legRows,
    packageTripRows,
    stayRow,
    tripDates,
} from './package-booking';
import { quoteParties } from './use-trip-stays';

const lodge: App.Data.Packages.TripLodgeOptionData = {
    id: 9,
    code: 'ES2111',
    name: 'Tanini Kinabatangan',
    isThis: false,
    roomTypes: [
        {
            id: 11,
            name: 'Dorm',
            isBed: true,
            maxAdults: 1,
            maxChildren: 0,
            enteredPlanId: null,
        },
        {
            id: 12,
            name: 'Chalet',
            isBed: false,
            maxAdults: 2,
            maxChildren: 2,
            enteredPlanId: null,
        },
    ],
    ratePlans: [
        {
            id: 31,
            name: 'TK02',
            roomTypeIds: [12],
            fixedNights: 2,
            companyAccess: 'everyone',
            companyAtDesk: true,
            companyIds: [],
            companyMarket: 'all',
            marketCompanyIds: [],
            isDayUse: false,
            dayUseMinHours: null,
            dayUseMaxHours: null,
            dayUseFrom: null,
            dayUseUntil: null,
            minRooms: null,
            maxRooms: null,
            groupRatePlanId: null,
        },
    ],
};

test('each stay starts the day the one before it ends', () => {
    expect(
        legDates(
            [{ nights: '1' }, { nights: '2' }, { nights: '' }],
            '2026-10-20',
        ),
    ).toEqual([
        { arrival: '2026-10-20', departure: '2026-10-21' },
        { arrival: '2026-10-21', departure: '2026-10-23' },
        { arrival: '2026-10-23', departure: '2026-10-24' },
    ]);
});

test('rows come from the package itinerary with the first room type picked', () => {
    const rows = legRows(
        {
            legs: [
                {
                    propertyId: null,
                    name: 'Hotel Sixty3',
                    isSeller: false,
                    defaultNights: 1,
                    ratePlanId: null,
                    roomTypes: [],
                },
                {
                    propertyId: 9,
                    name: 'Tanini Sepilok',
                    isSeller: false,
                    defaultNights: 2,
                    ratePlanId: 4,
                    roomTypes: [{ value: '12', label: 'Chalet' }],
                },
            ],
        },
        '2026-10-20',
    );

    expect(rows[0]).toMatchObject({
        property_id: '',
        hotel_name: 'Hotel Sixty3',
        nights: '1',
    });
    expect(rows[1]).toMatchObject({
        kind: 'partner',
        property_id: '9',
        room_type_id: '12',
        nights: '2',
        arrival: '2026-10-21',
        departure: '2026-10-23',
    });
});

test('with custom dates each stay keeps its own dates; without, they chain', () => {
    const rows = [
        {
            ...stayRow(lodge, '2026-10-20'),
            nights: '1',
            departure: '2026-10-21',
        },
        {
            ...stayRow(lodge, '2026-10-25'),
            nights: '2',
            departure: '2026-10-27',
        },
    ];

    expect(tripDates(rows, '2026-10-20', true)).toEqual([
        { arrival: '2026-10-20', departure: '2026-10-21' },
        { arrival: '2026-10-25', departure: '2026-10-27' },
    ]);
    expect(tripDates(rows, '2026-10-20', false)[1]).toEqual({
        arrival: '2026-10-21',
        departure: '2026-10-23',
    });
});

test('a new paid stay takes the first plan of its lodge, its room type and its fixed nights', () => {
    expect(stayRow(lodge, '2026-10-20')).toMatchObject({
        kind: 'stay',
        property_id: '9',
        rate_plan_id: '31',
        room_type_id: '12',
        nights: '2',
        departure: '2026-10-22',
    });
});

test('custom dates flag an overlap on both stays and a gap before the later one', () => {
    expect(
        dateNotes([
            { arrival: '2026-10-20', departure: '2026-10-22' },
            { arrival: '2026-10-21', departure: '2026-10-23' },
        ]),
    ).toEqual([
        { overlaps: 1, gapBefore: null },
        { overlaps: 0, gapBefore: null },
    ]);
    expect(
        dateNotes([
            { arrival: '2026-10-20', departure: '2026-10-21' },
            { arrival: '2026-10-23', departure: '2026-10-24' },
        ])[1],
    ).toEqual({ overlaps: null, gapBefore: '2026-10-21' });
});

test('a bed room type is quoted one bed per adult and a bed of its own per child', () => {
    expect(
        quoteParties({
            adults: 2,
            childAges: [8, 5],
            roomTypeId: '11',
            isBed: true,
        }),
    ).toEqual([
        { adults: 1, childAges: [], beds: 2 },
        { adults: 0, childAges: [8], beds: 1 },
        { adults: 0, childAges: [5], beds: 1 },
    ]);
    expect(
        quoteParties({
            adults: 2,
            childAges: [8],
            roomTypeId: '12',
            isBed: false,
        }),
    ).toEqual([{ adults: 2, childAges: [8], beds: 1 }]);
});

test("another lodge's package starts the trip with a paid stay at this lodge", () => {
    const option = {
        legs: [
            {
                propertyId: 7,
                name: 'Lembah Hijau',
                isSeller: true,
                defaultNights: 1,
                ratePlanId: 50,
                roomTypes: [{ value: '70', label: 'River View' }],
            },
        ],
    };

    const rows = packageTripRows(option, lodge, '2026-10-20');

    expect(
        rows.map((row) => [
            row.kind,
            row.property_id,
            row.arrival,
            row.departure,
        ]),
    ).toEqual([
        ['stay', '9', '2026-10-20', '2026-10-22'],
        ['seller', '7', '2026-10-22', '2026-10-23'],
    ]);
    expect(
        packageTripRows(
            { legs: [{ ...option.legs[0], propertyId: 9 }] },
            lodge,
            '2026-10-20',
        ).map((row) => row.kind),
    ).toEqual(['seller']);
});
