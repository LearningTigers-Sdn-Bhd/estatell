import { Link } from '@inertiajs/react';
import { Building, Cable, CalendarPlus, TriangleAlert } from 'lucide-react';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { adminUrl } from '@/components/pms/channels/manager-tabs';
import { shortTime } from '@/components/pms/channels/manager-time';
import { EmptyState } from '@/components/pms/empty-state';
import { StatCard } from '@/components/pms/stat-card';
import { StatusBadge } from '@/components/pms/status-badge';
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

export default function AdminChannelManagerOverview({
    overview,
    ...shell
}: Props) {
    return (
        <AdminManagerShell tab="overview" {...shell}>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    icon={Building}
                    label="Properties"
                    value={overview.properties}
                    hint="On the Channel Manager"
                />
                <StatCard
                    icon={Cable}
                    label="Channels live"
                    value={overview.live}
                    hint="Sending and receiving"
                />
                <StatCard
                    icon={TriangleAlert}
                    label="Need action"
                    value={overview.needAction}
                    hint="Alerts and bookings not saved"
                />
                <StatCard
                    icon={CalendarPlus}
                    label="Bookings today"
                    value={overview.bookingsToday}
                    hint="New, since midnight"
                />
            </div>

            {overview.rows.length === 0 ? (
                <EmptyState
                    icon={Cable}
                    title="No property is on the Channel Manager yet"
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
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
                                        <StatusBadge status={row.status} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}

            {overview.latest.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h2 className="font-heading text-base font-medium">
                        Latest
                    </h2>
                    <ul className="flex flex-col divide-y rounded-xl border">
                        {overview.latest.map((event, position) => (
                            <li
                                key={position}
                                className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-sm"
                            >
                                <span className="w-28 shrink-0 text-muted-foreground tabular-nums">
                                    {shortTime(event.at)}
                                </span>
                                <span className="font-medium">
                                    {event.propertyName}
                                </span>
                                <StatusBadge status={event.badge} />
                                <span className="min-w-0 text-muted-foreground">
                                    {event.text}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </AdminManagerShell>
    );
}

AdminChannelManagerOverview.layout = adminManagerLayout('overview');
