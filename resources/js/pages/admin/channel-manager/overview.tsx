import { Link } from '@inertiajs/react';
import { Cable, Radio } from 'lucide-react';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { ManagerSources } from '@/components/pms/channels/manager-sources';
import { adminUrl } from '@/components/pms/channels/manager-tabs';
import { shortTime, timeAgo } from '@/components/pms/channels/manager-time';
import { EmptyState } from '@/components/pms/empty-state';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    Card,
    CardAction,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Props = AdminManagerProps & {
    overview: App.Data.Channels.Dashboard.AdminOverviewData;
};

/**
 * The dashboard, laid out as the channel manager's own: Booking sources and the properties on the left, the live
 * feed of bookings and alerts on the right.
 */
export default function AdminChannelManagerOverview({
    overview,
    ...shell
}: Props) {
    return (
        <AdminManagerShell tab="overview" {...shell}>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="flex min-w-0 flex-col gap-4">
                    <ManagerSources
                        sources={overview.sources}
                        from={overview.sourcesFrom}
                        detailsHref={adminUrl('bookings', shell.selected)}
                    />

                    <Card>
                        <CardHeader className="border-b">
                            <CardTitle>Properties</CardTitle>
                            <CardAction className="text-sm text-muted-foreground tabular-nums">
                                {overview.live} channels live ·{' '}
                                {overview.needAction} need action
                            </CardAction>
                        </CardHeader>
                        <CardContent>
                            {overview.rows.length === 0 ? (
                                <EmptyState
                                    icon={Cable}
                                    title="No property is on the Channel Manager yet"
                                />
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Property</TableHead>
                                            <TableHead>Channels</TableHead>
                                            <TableHead>Last sent</TableHead>
                                            <TableHead>Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {overview.rows.map((row) => (
                                            <TableRow key={row.code}>
                                                <TableCell className="font-medium">
                                                    <Link
                                                        href={adminUrl(
                                                            'channels',
                                                            row.code,
                                                        )}
                                                        className="hover:underline"
                                                    >
                                                        {row.name}
                                                    </Link>
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    {[
                                                        ...row.live,
                                                        row.notFinished > 0 &&
                                                            `${row.notFinished} not live`,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                </TableCell>
                                                <TableCell className="tabular-nums">
                                                    {shortTime(row.lastSentAt)}
                                                </TableCell>
                                                <TableCell>
                                                    <StatusBadge
                                                        status={row.status}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="min-w-0">
                    <CardHeader className="border-b">
                        <CardTitle>Live feed events</CardTitle>
                        <CardAction className="text-sm text-muted-foreground tabular-nums">
                            {overview.bookingsToday} new today
                        </CardAction>
                    </CardHeader>
                    <CardContent>
                        {overview.latest.length === 0 ? (
                            <EmptyState icon={Radio} title="Nothing yet" />
                        ) : (
                            <ol className="flex flex-col">
                                {overview.latest.map((event, position) => (
                                    <li
                                        key={position}
                                        className="grid grid-cols-[6rem_1rem_minmax(0,1fr)] gap-x-2 border-b py-3 last:border-b-0"
                                    >
                                        <span className="text-right text-xs text-muted-foreground tabular-nums">
                                            {timeAgo(event.at)}
                                        </span>
                                        <span
                                            aria-hidden
                                            className="flex justify-center pt-1"
                                        >
                                            <span className="size-1.5 rounded-full bg-primary" />
                                        </span>
                                        <span className="flex min-w-0 flex-col items-start gap-1">
                                            <StatusBadge status={event.badge} />
                                            <span className="font-medium">
                                                {event.propertyName}
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {event.text}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AdminManagerShell>
    );
}

AdminChannelManagerOverview.layout = adminManagerLayout('overview');
