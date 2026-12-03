import { MessagesSquare } from 'lucide-react';
import type { AiThreadRow } from '@/components/pms/ai-chats/ai-threads-table';
import { ContactDateTime } from '@/components/pms/ai-chats/contact-date-time';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { EmptyState } from '@/components/pms/empty-state';
import { StatusBadge } from '@/components/pms/status-badge';

const column = dataTableColumns<AiThreadRow>();

const columns = [
    column.accessor('startedAt', {
        id: 'started',
        header: 'Started',
        enableSorting: false,
        cell: (info) => <ContactDateTime at={info.getValue()} />,
    }),
    column.accessor('status', {
        id: 'status',
        header: 'Status',
        enableSorting: false,
        cell: (info) => <StatusBadge status={info.getValue()} />,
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
    column.accessor('turns', {
        id: 'turns',
        header: 'Turns',
        enableSorting: false,
        cell: (info) => <span className="tabular-nums">{info.getValue()}</span>,
    }),
    column.accessor('lastMessageAt', {
        id: 'last_message',
        header: 'Last message',
        enableSorting: false,
        cell: (info) => <ContactDateTime at={info.getValue()} />,
    }),
];

/** The chats of one contact, newest first. A row opens the chat Sheet. */
export function ContactThreadsTable({
    threads,
    onOpen,
}: {
    threads: Illuminate.LengthAwarePaginator<number, AiThreadRow>;
    onOpen: (row: AiThreadRow) => void;
}) {
    return (
        <DataTable
            columns={columns}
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
            empty={<EmptyState icon={MessagesSquare} title="No chats yet" />}
        />
    );
}
