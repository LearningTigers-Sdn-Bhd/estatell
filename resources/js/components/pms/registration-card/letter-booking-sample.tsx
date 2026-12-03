import { LetterBookingDetails } from '@/components/pms/letter-booking-details';

/**
 * The booking details of a confirmation letter, with sample details, for the letter editor preview. The printed
 * letter fills it from the booking and the Layout tab.
 */
export function LetterBookingSample({
    values,
}: {
    values: Record<string, string>;
}) {
    const rows = [
        ['Arrival', values.arrival_date],
        ['Departure', values.departure_date],
        ['Length of stay', `${values.nights} nights`],
        ['Rooms', `Deluxe King, 2 adults (${values.guest_name})`],
        ['Included', 'Breakfast'],
        ['Total', 'MYR 2,004.00'],
    ];

    return (
        <LetterBookingDetails
            heading="Your booking"
            label="Your booking (sample)"
            rows={rows.map(([label, value]) => ({ label, lines: [value] }))}
        />
    );
}
