import { Link } from '@inertiajs/react';
import { Cable, CirclePlus } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ConnectionActionsMenu } from '@/components/pms/channels/connection-actions';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { adminUrl } from '@/components/pms/channels/manager-tabs';
import { RefreshButton } from '@/components/pms/channels/manager-toolbar';
import { OtaLogo, OtaName } from '@/components/pms/channels/ota-logo';
import { formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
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
    const [search, setSearch] = useState('');
    const [ota, setOta] = useState('');
    const [status, setStatus] = useState('');
    const otas = useMemo(
        () =>
            [...new Set(channels.map((channel) => channel.ota.name))]
                .sort()
                .map((name) => ({
                    value: name,
                    label: name,
                    icon: <OtaLogo name={name} />,
                })),
        [channels],
    );
    const statuses = useMemo(
        () =>
            [
                ...new Map(
                    channels.flatMap((channel) =>
                        channel.ota.status
                            ? [
                                  [
                                      channel.ota.status.value,
                                      channel.ota.status.label,
                                  ] as const,
                              ]
                            : [],
                    ),
                ),
            ].map(([value, label]) => ({ value, label })),
        [channels],
    );
    const shown = useMemo(() => {
        const text = search.trim().toLowerCase();

        return channels.filter(
            (channel) =>
                (ota === '' || channel.ota.name === ota) &&
                (status === '' || channel.ota.status?.value === status) &&
                (text === '' ||
                    [
                        channel.ota.name,
                        channel.propertyName,
                        channel.propertyCode,
                        channel.ota.hotelId,
                    ]
                        .join(' ')
                        .toLowerCase()
                        .includes(text)),
        );
    }, [channels, search, ota, status]);

    return (
        <AdminManagerShell tab="channels" {...shell}>
            <FilterBar
                search={search}
                onSearchChange={setSearch}
                searchPlaceholder="Search channel, property or hotel ID"
            >
                <EnumSelect
                    options={otas}
                    value={ota}
                    onValueChange={setOta}
                    allLabel="All channels"
                    aria-label="Channel"
                    className="w-44"
                />
                <EnumSelect
                    options={statuses}
                    value={status}
                    onValueChange={setStatus}
                    allLabel="All statuses"
                    aria-label="Status"
                    className="w-40"
                />
                <RefreshButton only={['channels']} />
                {shell.selected ? (
                    <Link
                        href={propertyChannels(shell.selected)}
                        className={buttonVariants()}
                    >
                        <CirclePlus data-icon="inline-start" />
                        Create
                    </Link>
                ) : (
                    <Button disabled title="Choose a property first">
                        <CirclePlus data-icon="inline-start" />
                        Create
                    </Button>
                )}
            </FilterBar>

            {shown.length === 0 ? (
                <EmptyState
                    icon={Cable}
                    title={
                        search || ota || status
                            ? 'No channel matches the filters'
                            : 'No channel is connected yet'
                    }
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Title</TableHead>
                                <TableHead>Channel</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">
                                    Actions
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {shown.map((channel) => (
                                <TableRow key={channel.id}>
                                    <TableCell>
                                        <span className="flex flex-col">
                                            {channel.ota.name} -{' '}
                                            {channel.propertyName}
                                            {channel.ota.hotelId && (
                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                    Hotel ID{' '}
                                                    {channel.ota.hotelId}
                                                </span>
                                            )}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <OtaName name={channel.ota.name} />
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
                                    <TableCell>
                                        <ConnectionActionsMenu
                                            code={channel.propertyCode}
                                            ota={channel.ota}
                                            logsHref={adminUrl(
                                                'activity',
                                                channel.propertyCode,
                                            )}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </AdminManagerShell>
    );
}

AdminChannelManagerChannels.layout = adminManagerLayout('channels');
