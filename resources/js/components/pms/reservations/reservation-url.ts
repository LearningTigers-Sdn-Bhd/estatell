import { show as showGuest } from '@/routes/guests';
import { show } from '@/routes/reservations';

type Item = Pick<
    App.Data.Reservations.ReservationListItemData,
    'id' | 'propertyCode'
>;

/** The property part of a row's URL: a group-mode row names its property; on a property's list the URL default fills it. */
function property(item: Item): { property?: string } {
    return item.propertyCode ? { property: item.propertyCode } : {};
}

/** The reservation page of a list row or card. */
export function reservationUrl(item: Item): string {
    return show.url({ ...property(item), reservation: item.id });
}

/** The guest page of a row's booker. */
export function bookerUrl(item: Item, guest: number): string {
    return showGuest.url({ ...property(item), guest });
}
