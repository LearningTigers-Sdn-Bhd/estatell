import { MessageCircle } from 'lucide-react';
import { timeAgo } from '@/components/pms/ai-chats/ai-threads-table';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { EmptyState } from '@/components/pms/empty-state';
import { Badge } from '@/components/ui/badge';

export type OtaThreadRow = App.Data.Channels.Messages.ChannelThreadRowData;

const column = dataTableColumns<OtaThreadRow>();

/** Waiting while the guest has the last word, Closed when the OTA closed the chat, else Answered. */
export function OtaThreadStatus({ row }: { row: OtaThreadRow }) {
    if (row.isClosed) {
        return <Badge variant="outline">Closed</Badge>;
    }

    return row.waiting ? (
        <Badge variant="destructive">Waiting</Badge>
    ) : (
        <Badge variant="secondary">Answered</Badge>
    );
}

const columns = [
    column.accessor('lastMessageAt', {
        id: 'last_message',
        header: 'Last message',
        enableSorting: false,
        cell: (info) => {
            const at = info.getValue();

            return (
                <span className="tabular-nums">{at ? timeAgo(at) : '–'}</span>
            );
        },
    }),
    column.display({
        id: 'guest',
        header: 'Guest',
        cell: (info) => (
            <span className="block max-w-56 truncate">
                {info.row.original.guestName ?? 'Guest'}
            </span>
        ),
    }),
    column.accessor('channel', {
        id: 'channel',
        header: 'OTA',
        enableSorting: false,
    }),
    column.accessor('lastMessage', {
        id: 'message',
        header: 'Message',
        enableSorting: false,
        cell: (info) => (
            <span className="block max-w-96 truncate">
                {info.getValue() ?? '–'}
            </span>
        ),
    }),
    column.accessor('reservationReference', {
        id: 'reservation',
        header: 'Reservation',
        enableSorting: false,
        cell: (info) => info.getValue() ?? '–',
    }),
    column.display({
        id: 'status',
        header: 'Status',
        cell: (info) => <OtaThreadStatus row={info.row.original} />,
    }),
];

/** A server-paginated list of OTA guest chats. A row opens the chat Sheet. */
export function OtaThreadsTable({
    threads,
    waiting,
    onOpen,
}: {
    threads: Illuminate.LengthAwarePaginator<number, OtaThreadRow>;
    /** The Waiting view, for its empty text. */
    waiting: boolean;
    onOpen: (row: OtaThreadRow) => void;
}) {
    return (
        <DataTable
            columns={columns}
            data={threads.data}
            getRowId={(row) => String(row.id)}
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
                <EmptyState
                    icon={MessageCircle}
                    title={
                        waiting
                            ? 'No guest is waiting for a reply'
                            : 'No OTA messages yet'
                    }
                    description="Messages guests send on Booking.com and Expedia show here."
                />
            }
        />
    );
}
