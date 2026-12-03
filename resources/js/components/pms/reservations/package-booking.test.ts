import { expect, test } from 'vite-plus/test';
import { legDates, legRows } from './package-booking';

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
    const rows = legRows({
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
    });

    expect(rows[0]).toMatchObject({
        property_id: '',
        hotel_name: 'Hotel Sixty3',
        nights: '1',
    });
    expect(rows[1]).toMatchObject({
        property_id: '9',
        room_type_id: '12',
        nights: '2',
    });
});
