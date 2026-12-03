import { Bot, Copy } from 'lucide-react';
import { useMemo } from 'react';
import type { MouseEvent } from 'react';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { EmptyState } from '@/components/pms/empty-state';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { toast } from '@/components/ui/toast';

export type AiThreadRow = App.Data.AiAssistant.AiThreadRowData;

/** How long ago, as "12 min", "2 h 10 min" or "3 days". */
export function timeAgo(at: string): string {
    const minutes = Math.max(
        0,
        Math.round((Date.now() - new Date(at).getTime()) / 60000),
    );

    if (minutes < 60) {
        return `${minutes} min`;
    }

    if (minutes < 48 * 60) {
        return `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
    }

    return `${Math.round(minutes / 1440)} days`;
}

/** The stay's guest and room, the name n8n sent, or "Lobby guest" ("Guest" on the chat API) when unknown. */
export function guestLabel(row: AiThreadRow): string {
    if (!row.guestName) {
        return row.place === 'api' ? 'Guest' : 'Lobby guest';
    }

    return row.roomNumber
        ? `${row.guestName} · ${row.roomNumber}`
        : row.guestName;
}

type Layout = App.Data.Reports.ReportLayoutData;

const column = dataTableColumns<AiThreadRow>();

/** Shows the first 8 characters of the thread id, with a button that copies the whole id. */
function ThreadIdCell({ id }: { id: string }) {
    const copy = async (event: MouseEvent) => {
        event.stopPropagation();
        await navigator.clipboard.writeText(id);
        toast.add({ title: 'Thread ID copied.', type: 'success' });
    };

    return (
        <span className="flex items-center gap-1">
            <span className="font-mono text-xs">{id.slice(0, 8)}</span>
            <Button
                type="button"
                variant="ghost"
                size="icon-xs"
                aria-label="Copy thread ID"
                onClick={copy}
            >
                <Copy />
            </Button>
        </span>
    );
}

/** Every column, its id being the layout key. */
const allColumns = [
    column.accessor('lastMessageAt', {
        id: 'last_message',
        header: 'Last message',
        enableSorting: false,
        cell: (info) => (
            <span className="tabular-nums">{timeAgo(info.getValue())}</span>
        ),
    }),
    column.accessor('id', {
        id: 'thread_id',
        header: 'Thread ID',
        enableSorting: false,
        cell: (info) => <ThreadIdCell id={info.getValue()} />,
    }),
    column.display({
        id: 'guest',
        header: 'Guest',
        cell: (info) => (
            <span className="block max-w-56 truncate">
                {info.row.original.guestName ??
                    (info.row.original.place === 'api'
                        ? 'Guest'
                        : 'Lobby guest')}
            </span>
        ),
    }),
    column.accessor('guestPhone', {
        id: 'whatsapp',
        header: 'WhatsApp',
        enableSorting: false,
        cell: (info) => (
            <span className="tabular-nums">{info.getValue() ?? '–'}</span>
        ),
    }),
    column.accessor('placeLabel', {
        id: 'place',
        header: 'Place',
        enableSorting: false,
    }),
    column.accessor('roomNumber', {
        id: 'room',
        header: 'Room',
        enableSorting: false,
        cell: (info) => info.getValue() ?? '–',
    }),
    column.accessor('preview', {
        id: 'summary',
        header: 'Summary',
        enableSorting: false,
        cell: (info) => (
            <span
                className={
                    info.row.original.hasSummary
                        ? 'block max-w-96 truncate'
                        : 'block max-w-96 truncate text-muted-foreground'
                }
            >
                {info.getValue() ?? '–'}
            </span>
        ),
    }),
    column.accessor('status', {
        id: 'status',
        header: 'Status',
        enableSorting: false,
        cell: (info) => <StatusBadge status={info.getValue()} />,
    }),
    column.accessor('turns', {
        id: 'turns',
        header: 'Turns',
        enableSorting: false,
        cell: (info) => <span className="tabular-nums">{info.getValue()}</span>,
    }),
    column.accessor('escalatedAt', {
        id: 'handed_over',
        header: 'Handed over',
        enableSorting: false,
        cell: (info) => {
            const at = info.getValue();

            return (
                <span className="tabular-nums">{at ? timeAgo(at) : '–'}</span>
            );
        },
    }),
];

const columnsByKey = new Map(allColumns.map((one) => [one.id, one]));

/** The visible columns in the layout order. Guest always shows. */
function layoutColumns(layout: Layout) {
    return layout.columns
        .filter((one) => one.visible || one.key === 'guest')
        .flatMap((one) => columnsByKey.get(one.key) ?? []);
}

/**
 * A server-paginated list of AI chats. A row opens the chat Sheet.
 */
export function AiThreadsTable({
    threads,
    layout,
    handedOver,
    hasFilters,
    onClearFilters,
    onOpen,
}: {
    threads: Illuminate.LengthAwarePaginator<number, AiThreadRow>;
    /** The column layout, or the draft while the Layout Sheet is open. */
    layout: Layout;
    /** The Handed over tab, for its empty text. */
    handedOver: boolean;
    hasFilters: boolean;
    onClearFilters: () => void;
    onOpen: (row: AiThreadRow) => void;
}) {
    const columns = useMemo(() => layoutColumns(layout), [layout]);
    const columnAlign = Object.fromEntries(
        layout.columns.map((one) => [one.key, one.align]),
    );

    return (
        <DataTable
            columns={columns}
            columnAlign={columnAlign}
            data={threads.data}
            getRowId={(row) => row.id}
            sort=""
            onSortChange={() => undefined}
            onRowClick={onOpen}
            pagination={{
                currentPage: threads.meta.current_page,
                lastPage: threads.meta.last_page,
                from: threads.meta.from,
                to: threads.meta.to,
                total: threads.meta.total,
                prevUrl: threads.meta.prev_page_url,
                nextUrl: threads.meta.next_page_url,
            }}
            empty={
                hasFilters ? (
                    <EmptyState
                        icon={Bot}
                        title="No chats match these filters"
                        action={
                            <Button variant="outline" onClick={onClearFilters}>
                                Clear filters
                            </Button>
                        }
                    />
                ) : (
                    <EmptyState
                        icon={Bot}
                        title={
                            handedOver
                                ? 'No chats need the front desk'
                                : 'No chats yet'
                        }
                        description={
                            handedOver
                                ? 'When the AI assistant hands a chat over, it shows here.'
                                : 'Guest chats with the AI assistant show here.'
                        }
                    />
                )
            }
        />
    );
}
