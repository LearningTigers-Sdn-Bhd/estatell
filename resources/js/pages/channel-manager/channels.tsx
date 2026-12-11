import { Cable } from 'lucide-react';
import { HotelChannels } from '@/components/pms/channels/manager-hotel-channels';
import {
    HotelManagerShell,
    hotelManagerLayout,
} from '@/components/pms/channels/manager-shell';
import { EmptyState } from '@/components/pms/empty-state';

export default function ChannelManagerChannels({
    channels,
}: {
    channels: App.Data.Channels.Dashboard.HotelChannelData[];
}) {
    return (
        <HotelManagerShell tab="channels">
            {channels.length === 0 ? (
                <EmptyState icon={Cable} title="No channel is connected yet" />
            ) : (
                <HotelChannels channels={channels} />
            )}
        </HotelManagerShell>
    );
}

ChannelManagerChannels.layout = hotelManagerLayout('channels');
