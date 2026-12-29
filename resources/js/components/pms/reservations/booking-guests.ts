import type { GuestIdentityValue } from '@/components/pms/guest-identity-fields';
import { EMPTY_GUEST_DETAILS } from '@/components/pms/guests/guest-details-fields';
import type { GuestDetails } from '@/components/pms/guests/guest-details-fields';
import type { GuestMatchCriteria } from '@/hooks/use-guest-matches';
import type { UnitOption } from '@/components/pms/reservations/booking-lines';

/** A guest picked from the search or from a duplicate match. Both carry the profile a tab fills from. */
export type GuestLink =
    | App.Data.Guests.GuestOptionData
    | App.Data.Guests.GuestMatchData;

/**
 * One guest tab of the booking form. The first tab is the booker. `guest` links an existing guest; without it a new guest
 * is created on save. `stays_in` is the unit the guest stays in, as an index in the order the lines add units, or empty.
 */
export type BookingGuest = GuestDetails & {
    /** Client only: keeps the tab when another tab is removed. */
    key: string;
    guest: GuestLink | null;
    full_name: string;
    phone: string;
    email: string;
    identity?: GuestIdentityValue;
    stays_in: string;
};

let guestCount = 0;

/** A new guest tab. The nationality starts as the property's country, so staff only change it for a foreign guest. */
export function emptyGuest(staysIn = '', nationalityCode = ''): BookingGuest {
    guestCount += 1;

    return {
        ...EMPTY_GUEST_DETAILS,
        nationality_code: nationalityCode,
        key: `guest-${guestCount}`,
        guest: null,
        full_name: '',
        phone: '',
        email: '',
        stays_in: staysIn,
    };
}

/** Links the tab to an existing guest and fills every field from that guest. */
export function linkGuest(tab: BookingGuest, guest: GuestLink): BookingGuest {
    const { profile } = guest;
    const { identity: _identity, ...unlinked } = tab;

    return {
        ...unlinked,
        guest,
        full_name: guest.fullName,
        phone: guest.phone ?? '',
        email: guest.email ?? '',
        nationality_code: profile.nationalityCode ?? '',
        date_of_birth: profile.dateOfBirth ?? '',
        gender: profile.gender ?? '',
        preferred_locale: profile.preferredLocale ?? '',
        address_line1: profile.addressLine1 ?? '',
        address_line2: profile.addressLine2 ?? '',
        city: profile.city ?? '',
        state: profile.state ?? '',
        postal_code: profile.postalCode ?? '',
        country_code: profile.countryCode ?? '',
    };
}

/** The property of a guest picked from another property of the group, or null for a guest of this one. */
export function pickedFrom(guest: GuestLink | null): string | null {
    return guest !== null && 'propertyName' in guest
        ? guest.propertyName
        : null;
}

/** The details to look for a guest here who is the same person as a guest picked from another property. */
export function pickedCriteria(guest: GuestLink): GuestMatchCriteria {
    return {
        name: guest.fullName,
        email: guest.email ?? undefined,
        phone: guest.phone ?? undefined,
        date_of_birth: guest.profile.dateOfBirth ?? undefined,
    };
}

/** Unlinks the guest and keeps what is typed, so the tab becomes a new guest. */
export function unlinkGuest(tab: BookingGuest): BookingGuest {
    return { ...tab, guest: null };
}

const DETAIL_FIELDS = Object.keys(
    EMPTY_GUEST_DETAILS,
) as (keyof GuestDetails)[];

export const PROFILE_FIELDS = [
    'full_name',
    'phone',
    'email',
    ...DETAIL_FIELDS,
] as const;

/** Whether the typed profile of a row differs from what was loaded. */
export function profileChanged(
    current: BookingGuest,
    base: BookingGuest,
): boolean {
    return PROFILE_FIELDS.some((field) => current[field] !== base[field]);
}

/** Whether staff changed a detail or typed an ID for a picked guest, so saving the row updates the guest. */
export function guestEdited(tab: BookingGuest): boolean {
    return (
        tab.guest !== null &&
        (profileChanged(tab, linkGuest(tab, tab.guest)) ||
            (tab.identity?.identity_number ?? '') !== '')
    );
}

/** Whether any of the "More guest details" is filled, so the section opens by itself. */
export function hasDetails(tab: GuestDetails): boolean {
    return DETAIL_FIELDS.some((field) => tab[field] !== '');
}

/** The row label: the guest's name, or "Booker" or "Guest N" while it is empty. */
export function guestLabel(tab: BookingGuest, index: number): string {
    const name = tab.full_name.trim();

    if (name !== '') {
        return name;
    }

    return index === 0 ? 'Booker' : `Guest ${index + 1}`;
}

/**
 * Clears a "stays in" that no longer fits: it points past the units (a line was removed or its beds were reduced), or
 * the unit has more guests than it holds (its adults or children went down). The earlier tabs keep their unit.
 */
export function clampStaysIn(
    tabs: BookingGuest[],
    options: UnitOption[],
): BookingGuest[] {
    const counts = new Map<string, number>();
    let changed = false;
    const next = tabs.map((tab) => {
        if (tab.stays_in === '') {
            return tab;
        }

        const option = options[Number(tab.stays_in)];
        const count = (counts.get(tab.stays_in) ?? 0) + 1;

        if (option === undefined || count > option.capacity) {
            changed = true;

            return { ...tab, stays_in: '' };
        }

        counts.set(tab.stays_in, count);

        return tab;
    });

    return changed ? next : tabs;
}

/** The units that are full with the guests of the other tabs, so the select disables them for this tab. */
export function fullUnits(
    tabs: BookingGuest[],
    options: UnitOption[],
    exceptIndex: number,
): Set<string> {
    const counts = new Map<string, number>();

    tabs.forEach((tab, index) => {
        if (index !== exceptIndex && tab.stays_in !== '') {
            counts.set(tab.stays_in, (counts.get(tab.stays_in) ?? 0) + 1);
        }
    });

    return new Set(
        options
            .filter(
                (option) => (counts.get(option.value) ?? 0) >= option.capacity,
            )
            .map((option) => option.value),
    );
}

/** The first unit with space left for one more guest, for a new tab. Empty when every unit is full. */
export function firstUnitWithSpace(
    tabs: BookingGuest[],
    options: UnitOption[],
): string {
    const full = fullUnits(tabs, options, -1);

    return options.find((option) => !full.has(option.value))?.value ?? '';
}

/** How many guests the units hold in all, for the footer note when every unit is full. */
export function totalCapacity(options: UnitOption[]): number {
    return options.reduce((sum, option) => sum + option.capacity, 0);
}

/** The footer note once every unit is full, so staff know why **Add guest** is off. */
export function fullNote(capacity: number): string {
    return `Every unit is full. This booking holds ${capacity} ${capacity === 1 ? 'guest' : 'guests'}.`;
}

/**
 * The guest tabs as the server takes them. A linked guest sends only its id unless staff changed it, and a new guest
 * sends what was typed. Staff who may not manage guests never send a change.
 */
export function guestsPayload(tabs: BookingGuest[], canManageGuests: boolean) {
    return tabs.map((tab) => {
        const { key: _key, guest, identity, ...fields } = tab;

        const updates = canManageGuests && guestEdited(tab);

        if (guest !== null && !updates) {
            return {
                guest_id: guest.id,
                update_profile: false,
                stays_in: tab.stays_in,
            };
        }

        return {
            ...fields,
            ...identity,
            guest_id: guest?.id ?? '',
            update_profile: updates,
        };
    });
}

/** How many units have no guest staying in them, for the footer of the Guests table. */
export function unitsWithoutGuest(
    guests: BookingGuest[],
    unitCount: number,
): number {
    const filled = new Set(
        guests
            .filter((guest) => guest.stays_in !== '')
            .map((guest) => guest.stays_in),
    );

    return Math.max(0, unitCount - filled.size);
}
