import { addDays } from './booking-lines';

type PackageOption = App.Data.Packages.PackageBookingOptionData;

/** One stay row of the New package booking page. */
export type PackageLegRow = {
    /** A lodge id as text, or "" for a third-party hotel. */
    property_id: string;
    name: string;
    is_seller: boolean;
    nights: string;
    room_type_id: string;
    hotel_name: string;
    confirmation_number: string;
};

/** The package's suggested stays, as rows, with the first room type of each lodge picked. */
export function legRows(option: Pick<PackageOption, 'legs'>): PackageLegRow[] {
    return option.legs.map((leg) => ({
        property_id: leg.propertyId === null ? '' : String(leg.propertyId),
        name: leg.name,
        is_seller: leg.isSeller,
        nights: String(leg.defaultNights),
        room_type_id: leg.roomTypes[0]?.value ?? '',
        hotel_name: leg.propertyId === null ? leg.name : '',
        confirmation_number: '',
    }));
}

/**
 * The dates of each stay: the first starts on `start`, and each next one on the day the one before it ends. A blank or
 * bad night count counts as one night.
 */
export function legDates(
    rows: Pick<PackageLegRow, 'nights'>[],
    start: string,
): { arrival: string; departure: string }[] {
    let arrival = start;

    return rows.map((row) => {
        const nights = Math.max(1, Number.parseInt(row.nights, 10) || 1);
        const departure = addDays(arrival, nights);
        const dates = { arrival, departure };
        arrival = departure;

        return dates;
    });
}
