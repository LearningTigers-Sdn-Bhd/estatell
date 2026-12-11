import { Cable } from 'lucide-react';
import { HotelChannels } from '@/components/pms/channels/manager-hotel-channels';
import {
    HotelManagerShell,
    hotelManagerLayout,
} from '@/components/pms/channels/manager-shell';
import { shortTime } from '@/components/pms/channels/manager-time';
import { EmptyState } from '@/components/pms/empty-state';
import { StatusBadge } from '@/components/pms/status-badge';
import { Card, CardContent } from '@/components/ui/card';

const STATE = {
    success: 'OK',
    info: 'In progress',
    warning: 'Waiting',
    danger: 'Waiting',
    neutral: 'In progress',
};

export default function ChannelManagerOverview({
    overview,
}: {
    overview: App.Data.Channels.Dashboard.HotelOverviewData;
}) {
    return (
        <HotelManagerShell tab="overview">
            <Card>
                <CardContent className="flex flex-col gap-1">
                    <span className="flex flex-wrap items-center gap-2 font-heading text-lg font-semibold">
                        {overview.title}
                        <StatusBadge
                            status={{
                                value: overview.tone,
                                label: STATE[overview.tone],
                                tone: overview.tone,
                            }}
                        />
                    </span>
                    <span className="text-sm text-muted-foreground">
                        {overview.description}
                        {overview.lastSentAt &&
                            ` Last update sent ${shortTime(overview.lastSentAt)}.`}
                    </span>
                </CardContent>
            </Card>
            {overview.channels.length === 0 ? (
                <EmptyState icon={Cable} title="No channel is connected yet" />
            ) : (
                <HotelChannels channels={overview.channels} />
            )}
            <p className="text-sm text-muted-foreground">
                Need a change to a channel? Contact the estatell team.
            </p>
        </HotelManagerShell>
    );
}

ChannelManagerOverview.layout = hotelManagerLayout('overview');
