import { useState } from 'react';
import { ManagerMappings } from '@/components/pms/channels/manager-mappings';
import { shortTime } from '@/components/pms/channels/manager-time';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Channel = App.Data.Channels.Dashboard.HotelChannelData;

/** The hotel's channels, view only. The rooms and rates of one open in a side panel. */
export function HotelChannels({ channels }: { channels: Channel[] }) {
    const [open, setOpen] = useState<Channel | null>(null);

    return (
        <>
            <div className="overflow-x-auto rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Channel</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Live since</TableHead>
                            <TableHead>Bookings (30 days)</TableHead>
                            <TableHead>
                                <span className="sr-only">Rooms and rates</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {channels.map((channel, position) => (
                            <TableRow key={position}>
                                <TableCell className="font-medium">
                                    {channel.name}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge status={channel.status} />
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {shortTime(channel.since)}
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {channel.bookings}
                                </TableCell>
                                <TableCell className="text-right">
                                    {channel.mappings.length > 0 && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setOpen(channel)}
                                        >
                                            Rooms and rates
                                        </Button>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <ManagerMappings channel={open} onClose={() => setOpen(null)} />
        </>
    );
}
