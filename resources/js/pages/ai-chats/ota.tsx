import { Head, router } from '@inertiajs/react';
import { useCallback } from 'react';
import { aiChatTabs } from '@/components/pms/ai-chats/ai-chat-tabs';
import type { ChatInbox } from '@/components/pms/ai-chats/ai-chat-tabs';
import { OtaThreadSheet } from '@/components/pms/ai-chats/ota-thread-sheet';
import { OtaThreadsTable } from '@/components/pms/ai-chats/ota-threads-table';
import type { OtaThreadRow } from '@/components/pms/ai-chats/ota-threads-table';
import { PageHeader } from '@/components/pms/page-header';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { index } from '@/routes/ai-chats/ota';

type Status = 'waiting' | 'all';

type Props = {
    status: Status;
    threads: Illuminate.LengthAwarePaginator<number, OtaThreadRow>;
    waitingCount: number;
    selectedThread: App.Data.Channels.Messages.ChannelThreadData | null;
    chatInbox: ChatInbox;
};

/** The OTA messages tab: Booking.com and Expedia guest chats, answered by staff. */
export default function OtaMessagesIndex({
    status,
    threads,
    waitingCount,
    selectedThread,
    chatInbox,
}: Props) {
    const visit = useCallback(
        (
            changes: { status?: Status; thread?: number | null },
            only?: string[],
        ) => {
            const next = { status, ...changes };

            router.get(
                index.url(undefined, {
                    query: {
                        ...(next.status === 'all' ? { status: 'all' } : {}),
                        ...(changes.thread ? { thread: changes.thread } : {}),
                    },
                }),
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    ...(only ? { only } : {}),
                },
            );
        },
        [status],
    );

    return (
        <>
            <Head title="Chat handovers" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Chat handovers"
                    description="Guest messages from Booking.com and Expedia. Your reply goes to the guest on the OTA."
                />

                <TabLinks
                    activeTab="ota"
                    panelWidth="full"
                    className="gap-4"
                    tabs={aiChatTabs(0, chatInbox, waitingCount)}
                >
                    <div className="flex flex-col gap-4">
                        <ToggleGroup
                            value={[status]}
                            onValueChange={(value) => {
                                const picked = value[0] as Status | undefined;

                                if (picked && picked !== status) {
                                    visit({ status: picked });
                                }
                            }}
                            variant="outline"
                            aria-label="Show"
                        >
                            <ToggleGroupItem value="waiting">
                                Waiting for a reply
                            </ToggleGroupItem>
                            <ToggleGroupItem value="all">All</ToggleGroupItem>
                        </ToggleGroup>

                        <OtaThreadsTable
                            threads={threads}
                            waiting={status === 'waiting'}
                            onOpen={(row) =>
                                visit({ thread: row.id }, ['selectedThread'])
                            }
                        />
                    </div>
                </TabLinks>
            </div>

            <OtaThreadSheet
                thread={selectedThread}
                onClose={() => visit({ thread: null }, ['selectedThread'])}
            />
        </>
    );
}

OtaMessagesIndex.layout = (props: Props) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Chat handovers', href: index() }],
        aiChatTabs(0, props.chatInbox, props.waitingCount),
        'ota',
    ),
});
