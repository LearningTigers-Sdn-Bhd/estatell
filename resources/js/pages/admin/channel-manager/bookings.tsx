import { AdminBookings } from '@/components/pms/channels/admin-bookings';
import type { ManagerBookingsProps } from '@/components/pms/channels/manager-bookings';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';

type Props = AdminManagerProps & ManagerBookingsProps;

export default function AdminChannelManagerBookings({
    selected,
    properties,
    ...list
}: Props) {
    return (
        <AdminManagerShell
            tab="bookings"
            selected={selected}
            properties={properties}
        >
            <AdminBookings {...list} showProperty={selected === ''} />
        </AdminManagerShell>
    );
}

AdminChannelManagerBookings.layout = adminManagerLayout('bookings');
