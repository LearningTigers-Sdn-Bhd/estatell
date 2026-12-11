import {
    HotelManagerShell,
    hotelManagerLayout,
} from '@/components/pms/channels/manager-shell';
import { ManagerUpdates } from '@/components/pms/channels/manager-updates';

type Props = {
    updates: Illuminate.LengthAwarePaginator<
        number,
        App.Data.Channels.Dashboard.SentUpdateData
    >;
    status: string;
};

export default function ChannelManagerActivity({ updates, status }: Props) {
    return (
        <HotelManagerShell tab="activity">
            <ManagerUpdates updates={updates} status={status} />
        </HotelManagerShell>
    );
}

ChannelManagerActivity.layout = hotelManagerLayout('activity');
