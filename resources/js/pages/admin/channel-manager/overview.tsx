import { Link, router } from '@inertiajs/react';
import { Cable, Radio, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { ManagerSources } from '@/components/pms/channels/manager-sources';
import { adminUrl } from '@/components/pms/channels/manager-tabs';
import { shortTime, timeAgo } from '@/components/pms/channels/manager-time';
import { OtaLogo } from '@/components/pms/channels/ota-logo';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    Card,
    CardAction,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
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
    periods: EnumOption[];
};

/**
 * The dashboard, laid out as the channel manager's own: the dates and Compare with last year on top, Booking sources
 * and the properties on the left, the live feed of bookings and alerts on the right, one line each.
 */
export default function AdminChannelManagerOverview({
    overview,
    periods,
    ...shell
}: Props) {
    const [search, setSearch] = useState('');
    const rows = useMemo(() => {
        const text = search.trim().toLowerCase();

        return text === ''
            ? overview.rows
            : overview.rows.filter((row) =>
                  [row.name, row.code, ...row.live]
                      .join(' ')
                      .toLowerCase()
                      .includes(text),
              );
    }, [overview.rows, search]);
    const visit = (changes: { period?: string; compare?: boolean }) => {
        const period = changes.period ?? overview.period;
        const compare = changes.compare ?? overview.compare;

        router.get(
            adminUrl('overview', shell.selected, {
                ...(period === '30d' ? {} : { period }),
                ...(compare ? { compare: '1' } : {}),
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <AdminManagerShell tab="overview" {...shell}>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <EnumSelect
                    options={periods}
                    value={overview.period}
                    onValueChange={(period) => visit({ period })}
                    aria-label="Dates"
                    className="w-44"
                />
                <div className="flex items-center gap-2">
                    <Switch
                        id="compare-last-year"
                        checked={overview.compare}
                        onCheckedChange={(compare) => visit({ compare })}
                    />
                    <Label htmlFor="compare-last-year">
                        Compare with last year
                    </Label>
                </div>
            </div>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="flex min-w-0 flex-col gap-4">
                    <ManagerSources
                        sources={overview.sources}
                        from={overview.sourcesFrom}
                        to={overview.sourcesTo}
                        compare={overview.compare}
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
                        <CardContent className="flex flex-col gap-3">
                            {overview.rows.length > 1 && (
                                <InputGroup>
                                    <InputGroupInput
                                        type="search"
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        placeholder="Search properties"
                                        aria-label="Search properties"
                                    />
                                    <InputGroupAddon>
                                        <Search />
                                    </InputGroupAddon>
                                </InputGroup>
                            )}
                            {rows.length === 0 ? (
                                <EmptyState
                                    icon={Cable}
                                    title={
                                        search
                                            ? 'No property matches the search'
                                            : 'No property is on the Channel Manager yet'
                                    }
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
                                        {rows.map((row) => (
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
                            <ol className="flex flex-col divide-y">
                                {overview.latest.map((event, position) => (
                                    <li
                                        key={position}
                                        className="flex items-center gap-2 py-1.5 text-sm"
                                    >
                                        {event.ota ? (
                                            <OtaLogo
                                                name={event.ota}
                                                decorative={false}
                                            />
                                        ) : (
                                            <span
                                                aria-hidden
                                                className="flex size-5 shrink-0 items-center justify-center"
                                            >
                                                <span className="size-1.5 rounded-full bg-primary" />
                                            </span>
                                        )}
                                        <span className="min-w-0 flex-1 truncate">
                                            <span className="font-medium">
                                                {event.propertyName}
                                            </span>
                                            {event.text && (
                                                <span className="text-muted-foreground tabular-nums">
                                                    {' · '}
                                                    {event.text}
                                                </span>
                                            )}
                                        </span>
                                        <StatusBadge status={event.badge} />
                                        <span
                                            className="w-24 shrink-0 text-right text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                                            title={shortTime(event.at)}
                                        >
                                            {timeAgo(event.at)}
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
