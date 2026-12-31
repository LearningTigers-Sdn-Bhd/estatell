import { addDays, nightsBetween, planOpenToCompany } from './booking-lines';

type PackageOption = App.Data.Packages.PackageBookingOptionData;
type Lodge = App.Data.Packages.TripLodgeOptionData;

/**
 * What a stay of a trip is: the package's own stay at its lodge (the package price), a partner lodge of the package
 * (0.00), a paid stay on its lodge's own rate plan, or a third-party hotel (an itinerary row only).
 */
export type StayKind = 'seller' | 'partner' | 'stay' | 'hotel';

/** One stay row of the New trip page. */
export type PackageLegRow = {
    kind: StayKind;
    /** A lodge id as text, or "" for a third-party hotel. */
    property_id: string;
    name: string;
    is_seller: boolean;
    /** The position in the package's itinerary this row came from; unset for a stay staff added. */
    package_leg?: number;
    /** A paid stay's rate plan id as text; "" for the package's own stays. */
    rate_plan_id: string;
    nights: string;
    /** The stay's own dates, used with Custom dates on. */
    arrival: string;
    departure: string;
    room_type_id: string;
    hotel_name: string;
    confirmation_number: string;
    /** A paid stay's changed total for all its rooms, with its reason; unset or "" keeps the lodge's price. */
    override_total?: string;
    override_reason?: string;
};

/** Whether a paid stay row has a changed price. */
export function hasChangedPrice(leg: PackageLegRow): boolean {
    return leg.kind === 'stay' && (leg.override_total ?? '') !== '';
}

/** The package's suggested stays, as rows, with the first room type of each lodge picked. */
export function legRows(
    option: Pick<PackageOption, 'legs'>,
    start: string,
): PackageLegRow[] {
    const rows = option.legs.map((leg, index): PackageLegRow => ({
        kind: leg.isSeller
            ? 'seller'
            : leg.propertyId === null
              ? 'hotel'
              : 'partner',
        property_id: leg.propertyId === null ? '' : String(leg.propertyId),
        name: leg.name,
        is_seller: leg.isSeller,
        package_leg: index,
        rate_plan_id: '',
        nights: String(leg.defaultNights),
        arrival: '',
        departure: '',
        room_type_id: leg.roomTypes[0]?.value ?? '',
        hotel_name: leg.propertyId === null ? leg.name : '',
        confirmation_number: '',
    }));

    return withChainedDates(rows, start);
}

/** The rate plans of a lodge a paid stay may use: open to the picked company, overnight only. */
export function stayPlans(
    lodge: Lodge | undefined,
): App.Data.Reservations.RatePlanOptionData[] {
    return (lodge?.ratePlans ?? []).filter((plan) => !plan.isDayUse);
}

/** The room types of a lodge a plan sells, as select options. */
export function stayRoomTypes(
    lodge: Lodge | undefined,
    planId: string,
): { value: string; label: string }[] {
    const plan = lodge?.ratePlans.find((item) => String(item.id) === planId);

    return (lodge?.roomTypes ?? [])
        .filter((roomType) => !plan || plan.roomTypeIds.includes(roomType.id))
        .map((roomType) => ({
            value: String(roomType.id),
            label: roomType.name,
        }));
}

/**
 * A new paid stay at a lodge, starting on `arrival`: its first plan, the first room type that plan sells, and the
 * plan's fixed nights (a package) or one night.
 */
export function stayRow(lodge: Lodge, arrival: string): PackageLegRow {
    const plan = stayPlans(lodge)[0];
    const nights = plan?.fixedNights ?? 1;

    return {
        kind: 'stay',
        property_id: String(lodge.id),
        name: lodge.name,
        is_seller: false,
        rate_plan_id: plan ? String(plan.id) : '',
        nights: String(nights),
        arrival,
        departure: addDays(arrival, nights),
        room_type_id:
            stayRoomTypes(lodge, plan ? String(plan.id) : '')[0]?.value ?? '',
        hotel_name: '',
        confirmation_number: '',
    };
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

/** The rows with their own dates set from the chain, so turning Custom dates on keeps what was shown. */
export function withChainedDates(
    rows: PackageLegRow[],
    start: string,
): PackageLegRow[] {
    const dates = legDates(rows, start);

    return rows.map((row, index) => ({ ...row, ...dates[index] }));
}

/**
 * The dates the trip books: with Custom dates, each row's own; else the chain from `start`. Custom rows keep their
 * night count in step with their dates.
 */
export function tripDates(
    rows: PackageLegRow[],
    start: string,
    custom: boolean,
): { arrival: string; departure: string }[] {
    return custom
        ? rows.map((row) => ({
              arrival: row.arrival,
              departure: row.departure,
          }))
        : legDates(rows, start);
}

/** Rows in arrival order; a row with no dates yet stays last. */
export function sortByArrival(rows: PackageLegRow[]): PackageLegRow[] {
    return [...rows].sort((a, b) =>
        (a.arrival || '9999').localeCompare(b.arrival || '9999'),
    );
}

/**
 * For each row with Custom dates: the other row it overlaps, or the day the stay before it ends when it leaves nights
 * without a stay. Display only:
 * the server refuses an overlap again on save.
 */
export function dateNotes(
    dates: { arrival: string; departure: string }[],
): { overlaps: number | null; gapBefore: string | null }[] {
    return dates.map((stay, index) => {
        const overlaps = dates.findIndex(
            (other, otherIndex) =>
                otherIndex !== index &&
                stay.arrival !== '' &&
                other.arrival !== '' &&
                stay.arrival < other.departure &&
                other.arrival < stay.departure,
        );
        const previous = index > 0 ? dates[index - 1] : null;
        const gapBefore =
            previous && previous.departure && stay.arrival > previous.departure
                ? previous.departure
                : null;

        return { overlaps: overlaps === -1 ? null : overlaps, gapBefore };
    });
}

export { nightsBetween };

/**
 * The rows a trip starts with from a package: its suggested stays, led by a paid stay at this lodge when the package
 * has no stay here (another lodge's package), since a trip needs a stay at the lodge it is booked from.
 */
export function packageTripRows(
    option: Pick<PackageOption, 'legs'>,
    thisLodge: Lodge | undefined,
    start: string,
): PackageLegRow[] {
    const rows = legRows(option, start);

    if (
        !thisLodge ||
        rows.some((row) => row.property_id === String(thisLodge.id))
    ) {
        return rows;
    }

    return withChainedDates([stayRow(thisLodge, start), ...rows], start);
}

/** The rate plan value of a stay that keeps the package's price (its own stay) or 0.00 (a partner lodge). */
export const PACKAGE_PLAN = 'package';

/**
 * A row as a paid stay on its lodge's own plan: `values` over the row, with a plan, a room type and fixed nights that
 * go together. A plan the lodge does not have falls back to the first one open to the company.
 */
export function paidStay(
    row: PackageLegRow,
    values: Partial<PackageLegRow>,
    lodge: Lodge | undefined,
    companyId: string,
    arrival: string,
): PackageLegRow {
    const leg = { ...row, ...values };
    const plans = stayPlans(lodge).filter((plan) =>
        planOpenToCompany(plan, companyId),
    );
    const plan =
        plans.find((item) => String(item.id) === leg.rate_plan_id) ?? plans[0];
    const planId = plan ? String(plan.id) : '';
    const roomTypes = stayRoomTypes(lodge, planId);
    const nights = plan?.fixedNights ?? null;

    return {
        ...leg,
        kind: 'stay',
        is_seller: false,
        name: lodge?.name ?? leg.name,
        rate_plan_id: planId,
        room_type_id: roomTypes.some(
            (roomType) => roomType.value === leg.room_type_id,
        )
            ? leg.room_type_id
            : (roomTypes[0]?.value ?? ''),
        ...(nights !== null
            ? {
                  nights: String(nights),
                  departure: arrival ? addDays(arrival, nights) : '',
              }
            : {}),
    };
}

/**
 * The rows after staff pick a rate plan on one of the package's stays. A partner lodge can take a plan of its own, next
 * to the package, and go back to 0.00. The package's own stay holds the package price, so a plan of its own there ends
 * the package: every partner lodge then becomes a paid stay too. `endsPackage` says so.
 */
export function withStayPlan(
    rows: PackageLegRow[],
    position: number,
    planId: string,
    option: Pick<PackageOption, 'legs'> | undefined,
    lodges: Lodge[],
    companyId: string,
    dates: { arrival: string }[],
): { rows: PackageLegRow[]; endsPackage: boolean } {
    const lodgeOf = (row: PackageLegRow) =>
        lodges.find((lodge) => String(lodge.id) === row.property_id);
    const paid = (row: PackageLegRow, index: number, plan: string) =>
        paidStay(
            row,
            { rate_plan_id: plan },
            lodgeOf(row),
            companyId,
            dates[index]?.arrival ?? '',
        );
    const picked = rows[position];

    if (planId === PACKAGE_PLAN) {
        const leg = option?.legs[picked.package_leg ?? -1];

        if (picked.kind !== 'stay' || !leg) {
            return { rows, endsPackage: false };
        }

        const back: PackageLegRow = {
            ...picked,
            kind: 'partner',
            rate_plan_id: '',
            override_total: '',
            override_reason: '',
            room_type_id: leg.roomTypes.some(
                (roomType) => roomType.value === picked.room_type_id,
            )
                ? picked.room_type_id
                : (leg.roomTypes[0]?.value ?? ''),
        };

        return {
            rows: rows.map((row, index) => (index === position ? back : row)),
            endsPackage: false,
        };
    }

    const endsPackage = picked.kind === 'seller';

    return {
        rows: rows.map((row, index) => {
            const next =
                index === position
                    ? paid(row, index, planId)
                    : endsPackage && row.kind === 'partner'
                      ? paid(row, index, '')
                      : row;

            return endsPackage ? { ...next, package_leg: undefined } : next;
        }),
        endsPackage,
    };
}

/** The first day of the package: its price is read from its first stay, not from a paid stay before it. */
export function packageStart(
    rows: Pick<PackageLegRow, 'kind'>[],
    dates: { arrival: string }[],
): string {
    return dates[rows.findIndex((row) => row.kind !== 'stay')]?.arrival ?? '';
}
