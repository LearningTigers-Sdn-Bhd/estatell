import { router } from '@inertiajs/react';
import { History } from 'lucide-react';
import { shortTime } from '@/components/pms/channels/manager-time';
import { RefreshButton } from '@/components/pms/channels/manager-toolbar';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { toPaginationData } from '@/components/pms/pagination-footer';
import { StatusBadge } from '@/components/pms/status-badge';

type Row = App.Data.Channels.Dashboard.SentUpdateData;

const column = dataTableColumns<Row>();

/** The updates sent to the channels, newest first. `admin` adds the property, the error, the task and the tries. */
export function ManagerUpdates({
    updates,
    status,
    admin = false,
    showProperty = false,
    showFilters = true,
    filtered = false,
}: {
    updates: Illuminate.LengthAwarePaginator<number, Row>;
    status: string;
    admin?: boolean;
    showProperty?: boolean;
    /** False when the page shows the filters itself, above more than this table. */
    showFilters?: boolean;
    /** Whether a search or dates are set, for the empty state. */
    filtered?: boolean;
}) {
    const columns = [
        column.accessor('at', {
            header: 'Time',
            enableSorting: false,
            cell: (info) => (
                <span className="tabular-nums">
                    {shortTime(info.getValue())}
                </span>
            ),
        }),
        ...(showProperty
            ? [
                  column.accessor('propertyName', {
                      header: 'Property',
                      enableSorting: false,
                  }),
              ]
            : []),
        column.accessor('what', { header: 'Update', enableSorting: false }),
        column.accessor('roomType', {
            header: 'Room',
            enableSorting: false,
            cell: (info) =>
                [info.getValue(), info.row.original.ratePlan]
                    .filter(Boolean)
                    .join(' · '),
        }),
        column.accessor('dateFrom', {
            header: 'Dates',
            enableSorting: false,
            cell: (info) => (
                <span className="tabular-nums">
                    {formatDate(info.getValue())}
                    {info.row.original.dateTo !== info.getValue() &&
                        ` – ${formatDate(info.row.original.dateTo)}`}
                </span>
            ),
        }),
        column.accessor('status', {
            header: 'Status',
            enableSorting: false,
            cell: (info) => (
                <span className="flex max-w-96 flex-col items-start gap-1">
                    <StatusBadge status={info.getValue()} />
                    {info.row.original.error && (
                        <span className="text-xs whitespace-normal text-destructive">
                            {info.row.original.error}
                        </span>
                    )}
                </span>
            ),
        }),
        ...(admin
            ? [
                  column.accessor('attempts', {
                      header: 'Failed tries',
                      enableSorting: false,
                  }),
                  column.accessor('taskId', {
                      header: 'Task',
                      enableSorting: false,
                      cell: (info) => (
                          <span className="text-xs text-muted-foreground">
                              {info.getValue() ?? '—'}
                          </span>
                      ),
                  }),
              ]
            : []),
    ];

    const filter = (
        <EnumSelect
            options={[
                { value: 'sent', label: 'Sent' },
                { value: 'waiting', label: 'Waiting' },
                ...(admin ? [{ value: 'refused', label: 'Refused' }] : []),
            ]}
            value={status}
            onValueChange={(next) => {
                const url = new URL(window.location.href);

                url.searchParams.delete('page');

                if (next) {
                    url.searchParams.set('status', next);
                } else {
                    url.searchParams.delete('status');
                }

                router.get(
                    `${url.pathname}${url.search}`,
                    {},
                    {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    },
                );
            }}
            allLabel="All updates"
            aria-label="Status"
            className="w-44"
        />
    );

    return (
        <>
            {!showFilters ? null : admin ? (
                <div className="flex flex-wrap items-center gap-2">
                    {filter}
                    <div className="ms-auto">
                        <RefreshButton only={['updates', 'alerts']} />
                    </div>
                </div>
            ) : (
                filter
            )}
            <DataTable
                columns={columns}
                data={updates.data}
                getRowId={(row) => String(row.id)}
                sort=""
                onSortChange={() => {}}
                pagination={toPaginationData(updates.meta)}
                empty={
                    <EmptyState
                        icon={History}
                        title={
                            filtered || status
                                ? 'No update matches the filters'
                                : 'No updates yet'
                        }
                    />
                }
            />
        </>
    );
}
