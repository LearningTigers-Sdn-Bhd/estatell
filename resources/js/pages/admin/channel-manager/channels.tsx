import { Link } from '@inertiajs/react';
import { Cable, Plug } from 'lucide-react';
import { useState } from 'react';
import { ConnectionActions } from '@/components/pms/channels/connection-actions';
import { ManagerMappings } from '@/components/pms/channels/manager-mappings';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { shortTime } from '@/components/pms/channels/manager-time';
import { formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { channels as propertyChannels } from '@/routes/admin/properties';

type Channel = App.Data.Channels.Dashboard.AdminChannelData;
type Props = AdminManagerProps & { channels: Channel[] };

export default function AdminChannelManagerChannels({
    channels,
    ...shell
}: Props) {
    const [open, setOpen] = useState<Channel | null>(null);

    return (
        <AdminManagerShell tab="channels" {...shell}>
            {shell.selected && (
                <div className="flex justify-end">
                    <Link
                        href={propertyChannels(shell.selected)}
                        className={buttonVariants()}
                    >
                        <Plug data-icon="inline-start" />
                        Connect a channel
                    </Link>
                </div>
            )}
            {channels.length === 0 ? (
                <EmptyState icon={Cable} title="No channel is connected yet" />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {!shell.selected && (
                                    <TableHead>Property</TableHead>
                                )}
                                <TableHead>Channel</TableHead>
                                <TableHead>Hotel ID</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Live since</TableHead>
                                <TableHead>Mapped rates</TableHead>
                                <TableHead>Bookings (30 days)</TableHead>
                                <TableHead>
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {channels.map((channel) => (
                                <TableRow key={channel.id}>
                                    {!shell.selected && (
                                        <TableCell>
                                            {channel.propertyName}
                                        </TableCell>
                                    )}
                                    <TableCell className="font-medium">
                                        {channel.ota.name}
                                    </TableCell>
                                    <TableCell className="tabular-nums">
                                        {channel.ota.hotelId ?? '—'}
                                    </TableCell>
                                    <TableCell className="whitespace-normal">
                                        <div className="flex flex-col items-start gap-1">
                                            {channel.ota.status && (
                                                <StatusBadge
                                                    status={channel.ota.status}
                                                />
                                            )}
                                            {channel.removalDate && (
                                                <span className="text-xs text-destructive">
                                                    Deleted on{' '}
                                                    {formatDate(
                                                        channel.removalDate,
                                                    )}{' '}
                                                    unless it is started again
                                                </span>
                                            )}
                                            {channel.ota.lastError && (
                                                <span className="text-xs text-destructive">
                                                    {channel.ota.lastError}
                                                </span>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell className="tabular-nums">
                                        {shortTime(channel.since)}
                                    </TableCell>
                                    <TableCell>
                                        {channel.mappedRates > 0 ? (
                                            <Button
                                                variant="link"
                                                size="sm"
                                                onClick={() => setOpen(channel)}
                                            >
                                                {channel.mappedRates}
                                            </Button>
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="tabular-nums">
                                        {channel.bookings}
                                    </TableCell>
                                    <TableCell>
                                        <ConnectionActions
                                            code={channel.propertyCode}
                                            ota={channel.ota}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
            <ManagerMappings
                channel={
                    open && {
                        name: `${open.ota.name} · ${open.propertyName}`,
                        mappings: open.mappings,
                    }
                }
                onClose={() => setOpen(null)}
            />
        </AdminManagerShell>
    );
}

AdminChannelManagerChannels.layout = adminManagerLayout('channels');
