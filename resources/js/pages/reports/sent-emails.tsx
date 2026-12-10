import { Head, router } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { useCallback, useState } from 'react';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import {
    formatSentAt,
    GuestEmailCopySheet,
} from '@/components/pms/guest-email-copy-sheet';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { sentEmails } from '@/routes/reports';

type Row = App.Data.Notifications.GuestEmailSendRowData;
type Filters = {
    search: string;
    status: string;
    email: string;
    from: string;
    to: string;
};

type Props = {
    emails: Illuminate.LengthAwarePaginator<number, Row>;
    filters: Filters;
    sort: string;
    statuses: EnumOption[];
    emailOptions: EnumOption[];
    copy?: App.Data.Notifications.GuestEmailCopyData | null;
};

const EMPTY: Filters = { search: '', status: '', email: '', from: '', to: '' };

const column = dataTableColumns<Row>();

const columns = [
    column.accessor('sentAt', {
        id: 'sent_at',
        header: 'Sent',
        cell: (info) => (
            <span className="tabular-nums">
                {formatSentAt(info.getValue())}
            </span>
        ),
    }),
    column.accessor('reservationReference', {
        header: 'Booking',
        enableSorting: false,
        cell: (info) => info.getValue() ?? '—',
    }),
    column.accessor('recipient', {
        header: 'To',
        enableSorting: false,
        cell: (info) => (
            <span className="block max-w-64 truncate">
                {info.getValue()}
                {info.row.original.moreRecipients > 0 && (
                    <span className="text-muted-foreground">
                        {' '}
                        +{info.row.original.moreRecipients}
                    </span>
                )}
            </span>
        ),
    }),
    column.accessor('email', {
        header: 'Email',
        enableSorting: false,
    }),
    column.accessor('status', {
        header: 'Status',
        enableSorting: false,
        cell: (info) => (
            <span className="flex flex-wrap items-center gap-2">
                <StatusBadge status={info.getValue()} />
                {info.row.original.reason && (
                    <span className="text-xs text-muted-foreground">
                        {info.row.original.reason}
                    </span>
                )}
            </span>
        ),
    }),
];

export default function SentEmails({
    emails,
    filters,
    sort,
    statuses,
    emailOptions,
}: Props) {
    const [copyId, setCopyId] = useState<number | null>(null);

    const visit = useCallback(
        (changes: Partial<Filters & { sort: string }>) => {
            const next = { ...filters, sort, ...changes };
            const filter = Object.fromEntries(
                (Object.keys(EMPTY) as (keyof Filters)[])
                    .filter((key) => next[key] !== '')
                    .map((key) => [key, next[key]]),
            );

            router.get(
                sentEmails.url(undefined, {
                    query: {
                        ...(Object.keys(filter).length ? { filter } : {}),
                        ...(next.sort !== '-sent_at'
                            ? { sort: next.sort }
                            : {}),
                    },
                }),
                {},
                { preserveState: true, preserveScroll: true, replace: true },
            );
        },
        [filters, sort],
    );

    const hasFilters = Object.values(filters).some((value) => value !== '');

    return (
        <>
            <Head title="Sent emails" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Sent emails"
                    description="Every email sent to your guests, and whether it arrived. Times use the property's time zone."
                />
                <FilterBar
                    search={filters.search}
                    onSearchChange={(search) => visit({ search })}
                    searchPlaceholder="Search email address or subject"
                >
                    <EnumSelect
                        options={statuses}
                        value={filters.status}
                        onValueChange={(status) => visit({ status })}
                        allLabel="All statuses"
                        aria-label="Status"
                        className="w-44"
                    />
                    <EnumSelect
                        options={emailOptions}
                        value={filters.email}
                        onValueChange={(email) => visit({ email })}
                        allLabel="All emails"
                        aria-label="Email"
                        className="w-52"
                    />
                    <DateRangePicker
                        from={filters.from}
                        to={filters.to}
                        onChange={(from, to) => visit({ from, to })}
                        onClear={() => visit({ from: '', to: '' })}
                        clearLabel="All dates"
                        placeholder="All dates"
                        className="w-64"
                    />
                </FilterBar>
                <DataTable
                    columns={columns}
                    data={emails.data}
                    getRowId={(row) => String(row.id)}
                    sort={sort}
                    onSortChange={(next) => visit({ sort: next })}
                    onRowClick={(row) => setCopyId(row.id)}
                    pagination={{
                        currentPage: emails.meta.current_page,
                        lastPage: emails.meta.last_page,
                        from: emails.meta.from,
                        to: emails.meta.to,
                        total: emails.meta.total,
                        prevUrl: emails.meta.prev_page_url,
                        nextUrl: emails.meta.next_page_url,
                    }}
                    empty={
                        hasFilters ? (
                            <EmptyState
                                icon={Mail}
                                title="No emails match these filters"
                                action={
                                    <Button
                                        variant="outline"
                                        onClick={() => visit(EMPTY)}
                                    >
                                        Clear filters
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Mail}
                                title="No emails sent yet"
                                description="Emails to your guests will appear here."
                            />
                        )
                    }
                />
            </div>
            <GuestEmailCopySheet
                copyId={copyId}
                prop="copy"
                showBooking
                onClose={() => setCopyId(null)}
            />
        </>
    );
}

SentEmails.layout = {
    breadcrumbs: [{ title: 'Sent emails', href: sentEmails() }],
};
