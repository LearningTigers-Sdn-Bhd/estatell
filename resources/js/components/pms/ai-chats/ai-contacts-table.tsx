import { router } from '@inertiajs/react';
import { CircleCheck, Contact } from 'lucide-react';
import { ContactDateTime } from '@/components/pms/ai-chats/contact-date-time';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { EmptyState } from '@/components/pms/empty-state';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/ai-chats/contacts';

type Row = App.Data.AiAssistant.AiContactRowData;

const column = dataTableColumns<Row>();

const columns = [
    column.accessor('name', {
        id: 'name',
        header: 'Name',
        enableSorting: false,
        cell: (info) => (
            <span className="flex max-w-56 items-center gap-1.5">
                <span className="truncate font-medium group-hover/row:underline">
                    {info.getValue() ?? 'Guest'}
                </span>
                {info.row.original.isLinked && (
                    <CircleCheck
                        role="img"
                        aria-label="Linked to a guest"
                        className="size-4 shrink-0 text-success"
                    />
                )}
            </span>
        ),
    }),
    column.accessor('phone', {
        id: 'phone',
        header: 'Phone',
        enableSorting: false,
        cell: (info) => (
            <span className="tabular-nums">{info.getValue() ?? '–'}</span>
        ),
    }),
    column.accessor('channelLabel', {
        id: 'channel',
        header: 'Channel',
        enableSorting: false,
    }),
    column.accessor('threads', {
        id: 'threads',
        header: 'Threads',
        enableSorting: false,
        cell: (info) => <span className="tabular-nums">{info.getValue()}</span>,
    }),
    column.accessor('handovers', {
        id: 'handovers',
        header: 'Handovers',
        enableSorting: false,
        cell: (info) => <span className="tabular-nums">{info.getValue()}</span>,
    }),
    column.accessor('lastSeenAt', {
        id: 'last_message',
        header: 'Last message',
        enableSorting: false,
        cell: (info) => <ContactDateTime at={info.getValue()} />,
    }),
];

/** A server-paginated list of chat contacts. A row opens the contact page. */
export function AiContactsTable({
    contacts,
    hasFilters,
    onClearFilters,
}: {
    contacts: Illuminate.LengthAwarePaginator<number, Row>;
    hasFilters: boolean;
    onClearFilters: () => void;
}) {
    return (
        <DataTable
            columns={columns}
            data={contacts.data}
            getRowId={(row) => String(row.id)}
            sort=""
            onSortChange={() => undefined}
            onRowClick={(row) => router.visit(show.url({ contact: row.id }))}
            pagination={{
                currentPage: contacts.meta.current_page,
                lastPage: contacts.meta.last_page,
                from: contacts.meta.from,
                to: contacts.meta.to,
                total: contacts.meta.total,
                prevUrl: contacts.meta.prev_page_url,
                nextUrl: contacts.meta.next_page_url,
            }}
            empty={
                hasFilters ? (
                    <EmptyState
                        icon={Contact}
                        title="No contacts match these filters"
                        action={
                            <Button variant="outline" onClick={onClearFilters}>
                                Clear filters
                            </Button>
                        }
                    />
                ) : (
                    <EmptyState
                        icon={Contact}
                        title="No contacts yet"
                        description="Guests who message through the chat API show here."
                    />
                )
            }
        />
    );
}
