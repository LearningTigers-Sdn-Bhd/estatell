import { Head, Link, router } from '@inertiajs/react';
import { FileText, MessagesSquare } from 'lucide-react';
import type { ReactNode } from 'react';
import { AiThreadSheet } from '@/components/pms/ai-chats/ai-thread-sheet';
import type { AiThreadRow } from '@/components/pms/ai-chats/ai-threads-table';
import { ContactDateTime } from '@/components/pms/ai-chats/contact-date-time';
import { ContactMatches } from '@/components/pms/ai-chats/contact-matches';
import { ContactMenu } from '@/components/pms/ai-chats/contact-menu';
import { ContactThreadsTable } from '@/components/pms/ai-chats/contact-threads-table';
import { LinkContactDialog } from '@/components/pms/ai-chats/link-contact-dialog';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { buttonVariants } from '@/components/ui/button';
import { index as inbox } from '@/routes/ai-chats';
import { details, index, show } from '@/routes/ai-chats/contacts';
import { show as showGuest } from '@/routes/guests';

type Contact = App.Data.AiAssistant.AiContactData;
type Tab = 'threads' | 'details';

type Props = {
    tab: Tab;
    contact: Contact;
    matches: App.Data.AiAssistant.AiContactMatchData[];
    canLink: boolean;
    canViewGuest: boolean;
    /** Threads tab only. */
    threads?: Illuminate.LengthAwarePaginator<number, AiThreadRow>;
    selectedThread?: App.Data.AiAssistant.AiThreadData | null;
};

function contactTabs(contact: Contact): TabLink[] {
    return [
        {
            value: 'threads',
            label: `Threads (${contact.threads})`,
            title: 'Threads',
            icon: MessagesSquare,
            href: show.url({ contact: contact.id }),
        },
        {
            value: 'details',
            label: 'Details',
            icon: FileText,
            href: details.url({ contact: contact.id }),
        },
    ];
}

function linkBadge(contact: Contact): App.Data.Shared.BadgeData {
    if (contact.guestId === null) {
        return { value: 'not-linked', label: 'Not linked', tone: 'neutral' };
    }

    return contact.isGuestArchived
        ? { value: 'archived', label: 'Archived', tone: 'neutral' }
        : { value: 'linked', label: 'Linked', tone: 'success' };
}

function Detail({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-1">
            <dt className="text-sm font-medium text-muted-foreground">
                {title}
            </dt>
            <dd className="text-sm">{children}</dd>
        </div>
    );
}

export default function AiContactShow({
    tab,
    contact,
    matches,
    canLink,
    canViewGuest,
    threads,
    selectedThread = null,
}: Props) {
    const isLinked = contact.guestId !== null;
    const openThread = (thread: string | null) => {
        const page = threads?.meta.current_page ?? 1;

        router.get(
            show.url(
                { contact: contact.id },
                {
                    query: {
                        ...(page > 1 ? { page } : {}),
                        ...(thread ? { thread } : {}),
                    },
                },
            ),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['selectedThread'],
            },
        );
    };

    return (
        <>
            <Head title={contact.name ?? 'Guest'} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title={contact.name ?? 'Guest'}
                    badge={<StatusBadge status={linkBadge(contact)} />}
                    description={
                        <>
                            {[contact.channelLabel, contact.phone]
                                .filter(Boolean)
                                .join(' · ')}
                            {' · First chat '}
                            <ContactDateTime at={contact.firstSeenAt} />
                        </>
                    }
                    back={{ href: index.url(), label: 'Contacts' }}
                    actions={
                        <>
                            {!isLinked && canLink && (
                                <LinkContactDialog
                                    contactId={contact.id}
                                    suggestions={matches.map(
                                        ({ guest }) => guest,
                                    )}
                                />
                            )}
                            {contact.guestId !== null && canViewGuest && (
                                <Link
                                    href={showGuest.url({
                                        guest: contact.guestId,
                                    })}
                                    className={buttonVariants({
                                        variant: 'outline',
                                    })}
                                >
                                    Open guest profile
                                </Link>
                            )}
                            {isLinked && canLink && (
                                <ContactMenu contact={contact} />
                            )}
                        </>
                    }
                />

                <ContactMatches contactId={contact.id} matches={matches} />

                <TabLinks
                    activeTab={tab}
                    tabs={contactTabs(contact)}
                    panelWidth="full"
                    className="gap-4"
                >
                    {tab === 'threads' && threads ? (
                        <ContactThreadsTable
                            threads={threads}
                            onOpen={(row) => openThread(row.id)}
                        />
                    ) : (
                        <dl className="grid gap-5 sm:grid-cols-2">
                            <Detail title="Name in chat">
                                {contact.chatName ?? '–'}
                            </Detail>
                            <Detail title="Guest">
                                {contact.guestName ?? 'Not linked'}
                            </Detail>
                            <Detail title="Channel">
                                {contact.channelLabel}
                            </Detail>
                            <Detail title="Phone">
                                <span className="tabular-nums">
                                    {contact.phone ?? '–'}
                                </span>
                            </Detail>
                            <Detail title="First chat">
                                <ContactDateTime at={contact.firstSeenAt} />
                            </Detail>
                            <Detail title="Last message">
                                <ContactDateTime at={contact.lastSeenAt} />
                            </Detail>
                            <Detail title="Threads">{contact.threads}</Detail>
                            <Detail title="Handovers">
                                {contact.handovers}
                            </Detail>
                        </dl>
                    )}
                </TabLinks>
            </div>

            <AiThreadSheet
                thread={selectedThread}
                onClose={() => openThread(null)}
            />
        </>
    );
}

AiContactShow.layout = (props: Props) => ({
    breadcrumbs: withTabCrumb(
        [
            { title: 'Chat handovers', href: inbox() },
            { title: 'Contacts', href: index() },
            {
                title: props.contact.name ?? 'Guest',
                href: show({ contact: props.contact.id }),
            },
        ],
        contactTabs(props.contact),
        props.tab,
    ),
});
