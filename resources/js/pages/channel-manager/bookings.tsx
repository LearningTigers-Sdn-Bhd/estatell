import { ManagerBookings } from '@/components/pms/channels/manager-bookings';
import type { ManagerBookingsProps } from '@/components/pms/channels/manager-bookings';
import {
    HotelManagerShell,
    hotelManagerLayout,
} from '@/components/pms/channels/manager-shell';

/** The bookings the hotel's OTAs sent, view only. See docs/21-channels/08-channel-manager-pages.md#hotel-page. */
export default function ChannelManagerBookings(props: ManagerBookingsProps) {
    return (
        <HotelManagerShell tab="bookings">
            <ManagerBookings
                bookings={props.bookings}
                channels={props.channels}
                dates={props.dates}
                filters={props.filters}
            />
        </HotelManagerShell>
    );
}

ChannelManagerBookings.layout = hotelManagerLayout('bookings');
