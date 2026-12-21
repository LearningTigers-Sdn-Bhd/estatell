import { Head, router } from '@inertiajs/react';
import { useCallback } from 'react';
import { aiChatTabs } from '@/components/pms/ai-chats/ai-chat-tabs';
import type { ChatInbox } from '@/components/pms/ai-chats/ai-chat-tabs';
import { AiContactsTable } from '@/components/pms/ai-chats/ai-contacts-table';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { PageHeader } from '@/components/pms/page-header';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import { index as inbox } from '@/routes/ai-chats';
import { index } from '@/routes/ai-chats/contacts';

type Filters = {
    channel?: string;
    from?: string;
    to?: string;
    search?: string;
};

type Props = {
    contacts: Illuminate.LengthAwarePaginator<
        number,
        App.Data.AiAssistant.AiContactRowData
    >;
    filters: Filters;
    channels: EnumOption[];
    handedOverCount: number;
    chatInbox: ChatInbox;
};

export default function AiContactsIndex({
    contacts,
    filters,
    channels,
    handedOverCount,
    chatInbox,
}: Props) {
    const visit = useCallback(
        (changes: Filters) => {
            const filter = Object.fromEntries(
                Object.entries({ ...filters, ...changes }).filter(
                    ([, value]) => value,
                ),
            );

            router.get(
                index.url(undefined, {
                    query: Object.keys(filter).length ? { filter } : {},
                }),
                {},
                { preserveState: true, preserveScroll: true, replace: true },
            );
        },
        [filters],
    );

    return (
        <>
            <Head title="Chat contacts" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Chat handovers"
                    description="Guest chats the AI assistant hands to staff. Contact the guest, then resolve the handover."
                />

                <TabLinks
                    activeTab="contacts"
                    panelWidth="full"
                    className="gap-4"
                    tabs={aiChatTabs(handedOverCount, chatInbox)}
                >
                    <div className="flex flex-col gap-4">
                        <FilterBar
                            search={filters.search ?? ''}
                            onSearchChange={(search) => visit({ search })}
                            searchPlaceholder="Search name or phone"
                        >
                            <EnumSelect
                                options={channels}
                                value={filters.channel ?? ''}
                                onValueChange={(channel) => visit({ channel })}
                                allLabel="All channels"
                                aria-label="Channel"
                                className="w-48"
                            />
                            <DateRangePicker
                                from={filters.from ?? ''}
                                to={filters.to ?? ''}
                                onChange={(from, to) => visit({ from, to })}
                                onClear={() => visit({ from: '', to: '' })}
                                clearLabel="Any date"
                                placeholder="Any date"
                                aria-label="Last message"
                                className="w-64"
                            />
                        </FilterBar>

                        <AiContactsTable
                            contacts={contacts}
                            hasFilters={Object.values(filters).some(Boolean)}
                            onClearFilters={() =>
                                visit({
                                    channel: '',
                                    from: '',
                                    to: '',
                                    search: '',
                                })
                            }
                        />
                    </div>
                </TabLinks>
            </div>
        </>
    );
}

AiContactsIndex.layout = (props: Props) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Chat handovers', href: inbox() }],
        aiChatTabs(props.handedOverCount, props.chatInbox),
        'contacts',
    ),
});
