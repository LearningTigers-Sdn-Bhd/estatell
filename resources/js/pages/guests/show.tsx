import { Head } from '@inertiajs/react';
import { FileText, History, IdCard, StickyNote } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    GuestIdentityFields,
    emptyGuestIdentity,
} from '@/components/pms/guest-identity-fields';
import { useCameFrom } from '@/hooks/use-came-from';
import { DateText } from '@/components/pms/date-text';
import { AnonymizeGuestDialog } from '@/components/pms/guests/anonymize-guest-dialog';
import type { DocumentFormOptions } from '@/components/pms/guests/document-sheet';
import { DocumentsTab } from '@/components/pms/guests/documents-tab';
import { GuestForm, guestFormKey } from '@/components/pms/guests/guest-form';
import { GuestLinks } from '@/components/pms/guests/guest-links';
import { NotesTab } from '@/components/pms/guests/notes-tab';
import { PossibleDuplicates } from '@/components/pms/guests/possible-duplicates';
import { GuestSummary } from '@/components/pms/guests/guest-summary';
import { StaysTab } from '@/components/pms/guests/stays-tab';
import type { EnumOption } from '@/components/pms/enum-select';
import { GuestFlags } from '@/components/pms/guests/guest-flags';
import {
    BlacklistButton,
    VipButton,
} from '@/components/pms/guests/guest-actions';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Workspace } from '@/components/pms/workspace';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { index, show } from '@/routes/guests';
import { index as documentsTab } from '@/routes/guests/documents';
import { index as notesTab } from '@/routes/guests/notes';
import { index as staysTab } from '@/routes/guests/stays';

type Guest = App.Data.Guests.GuestData;
type Note = App.Data.Guests.GuestNoteData;
type Document = App.Data.Guests.GuestIdentityDocumentData;
type Tab = 'details' | 'notes' | 'stays' | 'documents';

type Props = {
    guest: Guest;
    tab: Tab;
    notes?: Note[];
    stays?: App.Data.Guests.GuestStayData[];
    /** The same person's stays at the other properties of the group. */
    linkedStays?: App.Data.Guests.GuestLinkedStayData[];
    staySummary: App.Data.Guests.GuestStaySummaryData;
    currency: App.Data.Property.CurrencyData | null;
    documents?: Document[];
    duplicates?: App.Data.Guests.GuestMatchData[];
    /** Guests of the group's other properties who are probably the same person. Only for staff who can link them. */
    linkSuggestions?: App.Data.Guests.GuestLinkSuggestionData[];
    retentionDays?: number | null;
    /** Set when the user can add and edit ID documents. */
    documentFormOptions?: DocumentFormOptions | null;
    /** Set when the guest can be edited here, otherwise the Details tab is read-only. */
    formOptions?: {
        countries: EnumOption[];
        genders: EnumOption[];
        locales: EnumOption[];
        tags: App.Data.Guests.TagData[];
    } | null;
    canManage: boolean;
    canBlacklist: boolean;
    canViewDocuments: boolean;
    canMerge: boolean;
    canAnonymize: boolean;
    /** The other properties of the group that have this guest. */
    linkedProperties: string[];
    /** The ones where an edit is copied to: empty while the group does not share guest profiles. */
    alsoUpdates: string[];
};

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="flex flex-col gap-1">
            <h2 className="text-sm font-medium text-muted-foreground">
                {title}
            </h2>
            <div className="text-sm">{children}</div>
        </section>
    );
}

const NOT_SET = <p className="text-muted-foreground">Not set</p>;

function Details({ guest }: { guest: Guest }) {
    const cityLine = [guest.postalCode, guest.city].filter(Boolean).join(' ');
    const address = [
        guest.addressLine1,
        guest.addressLine2,
        [cityLine, guest.state, guest.countryName].filter(Boolean).join(', '),
    ].filter(Boolean);
    const personal = [
        guest.nationalityName && `Nationality: ${guest.nationalityName}`,
        guest.genderLabel && `Gender: ${guest.genderLabel}`,
        guest.preferredLocaleLabel && `Language: ${guest.preferredLocaleLabel}`,
    ].filter(Boolean);

    return (
        <div className="flex flex-col gap-5">
            {guest.photoUrl && (
                <Section title="ID Photo / Portrait">
                    <div className="flex items-start gap-4">
                        <img
                            src={guest.photoUrl}
                            alt={`${guest.fullName} ID Portrait`}
                            className="h-28 w-24 rounded-lg border-2 border-border object-cover shadow-sm ring-1 ring-border"
                        />
                        <div className="flex flex-col gap-1 text-xs text-muted-foreground">
                            <span className="font-semibold text-foreground">
                                Verified Cardholder Portrait
                            </span>
                            <span>Stored on guest identity document</span>
                        </div>
                    </div>
                </Section>
            )}
            <Section title="Email">{guest.email ?? NOT_SET}</Section>
            <Section title="Phone">{guest.phone ?? NOT_SET}</Section>
            <Section title="Tags">
                {guest.tags.length ? (
                    <span className="flex flex-wrap gap-1">
                        {guest.tags.map((tag) => (
                            <Badge key={tag.id} variant="outline">
                                {tag.name}
                            </Badge>
                        ))}
                    </span>
                ) : (
                    NOT_SET
                )}
            </Section>
            <Section title="Address">
                {address.length
                    ? address.map((line) => <p key={line}>{line}</p>)
                    : NOT_SET}
            </Section>
            <Section title="Tax number (TIN)">
                {guest.tin ? <p>{guest.tin}</p> : NOT_SET}
            </Section>
            <Section title="Personal">
                {personal.length
                    ? personal.map((line) => <p key={line}>{line}</p>)
                    : NOT_SET}
                {guest.dateOfBirth && (
                    <p>
                        Date of birth: <DateText date={guest.dateOfBirth} />
                    </p>
                )}
            </Section>
        </div>
    );
}

/** The tabs of the guest page. Documents shows only to staff who may see them, and not once the guest is anonymized. */
function guestTabs(guest: Guest, canViewDocuments: boolean): TabLink[] {
    return [
        {
            value: 'details',
            label: 'Details',
            icon: FileText,
            href: show.url({ guest: guest.id }),
        },
        {
            value: 'notes',
            label: 'Notes',
            icon: StickyNote,
            href: notesTab.url({ guest: guest.id }),
        },
        {
            value: 'stays',
            label: 'Stays',
            icon: History,
            href: staysTab.url({ guest: guest.id }),
        },
        ...(canViewDocuments && guest.anonymizedAt === null
            ? [
                  {
                      value: 'documents',
                      label: 'Documents',
                      icon: IdCard,
                      href: documentsTab.url({ guest: guest.id }),
                  },
              ]
            : []),
    ];
}

export default function GuestShow({
    guest,
    tab,
    notes = [],
    stays = [],
    linkedStays = [],
    staySummary,
    currency,
    documents = [],
    duplicates = [],
    linkSuggestions = [],
    retentionDays = null,
    documentFormOptions = null,
    formOptions = null,
    canManage,
    canBlacklist,
    canViewDocuments,
    canMerge,
    canAnonymize,
    linkedProperties,
    alsoUpdates,
}: Props) {
    const back = useCameFrom(show.url({ guest: guest.id }), {
        href: index.url(),
        label: 'Guests',
    });
    const isAnonymized = guest.anonymizedAt !== null;
    const tabs = guestTabs(guest, canViewDocuments);

    return (
        <>
            <Head title={guest.fullName} />

            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 lg:overflow-hidden">
                <div className="flex items-center gap-4">
                    {guest.photoUrl && (
                        <img
                            src={guest.photoUrl}
                            alt={guest.fullName}
                            className="h-16 w-13 shrink-0 rounded-md border border-border object-cover shadow-xs ring-1 ring-border"
                        />
                    )}
                    <div className="min-w-0 flex-1">
                        <PageHeader
                            title={guest.fullName}
                            description={
                                <>
                                    Added <DateText date={guest.createdAt} />
                                </>
                            }
                            badge={
                                <GuestFlags
                                    isVip={guest.isVip}
                                    isReturning={staySummary.stays >= 2}
                                    isAnonymized={isAnonymized}
                                    isBlacklisted={guest.blacklistedAt !== null}
                                />
                            }
                            back={back}
                            actions={
                                <>
                                    {canManage && !isAnonymized && (
                                        <VipButton guest={guest} />
                                    )}
                                    {canBlacklist && !isAnonymized && (
                                        <BlacklistButton guest={guest} />
                                    )}
                                    {canAnonymize && !isAnonymized && (
                                        <AnonymizeGuestDialog
                                            guest={guest}
                                            linkedProperties={linkedProperties}
                                        />
                                    )}
                                </>
                            }
                        />
                    </div>
                </div>

                {isAnonymized && (
                    <Alert>
                        <AlertTitle>Archived</AlertTitle>
                        <AlertDescription>
                            This guest was archived on{' '}
                            <DateText date={guest.anonymizedAt} />. Personal
                            data was removed. Financial history is kept.
                        </AlertDescription>
                    </Alert>
                )}

                {guest.blacklistedAt && (
                    <Alert variant="destructive">
                        <AlertTitle>Blacklisted</AlertTitle>
                        <AlertDescription>
                            {guest.blacklistReason}
                        </AlertDescription>
                    </Alert>
                )}

                <TabLinks
                    tabs={tabs}
                    activeTab={tab}
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
                >
                    <Workspace
                        asideLabel="Guest summary"
                        aside={
                            <GuestSummary
                                guest={guest}
                                summary={staySummary}
                                currency={currency}
                                showEditLink={canManage && tab !== 'details'}
                            />
                        }
                    >
                        <>
                            {tab === 'stays' ? (
                                <StaysTab
                                    stays={stays}
                                    linkedStays={linkedStays}
                                    summary={staySummary}
                                    currency={currency}
                                />
                            ) : tab === 'notes' ? (
                                <NotesTab
                                    guest={guest}
                                    notes={notes}
                                    canAdd={canManage && !isAnonymized}
                                    shareWith={alsoUpdates}
                                />
                            ) : tab === 'documents' ? (
                                <DocumentsTab
                                    guest={guest}
                                    documents={documents}
                                    formOptions={documentFormOptions}
                                    alsoUpdates={alsoUpdates}
                                    retentionDays={retentionDays}
                                />
                            ) : (
                                <div className="flex flex-col gap-6">
                                    <GuestLinks
                                        guest={guest}
                                        linkedProperties={linkedProperties}
                                        alsoUpdates={alsoUpdates}
                                        suggestions={linkSuggestions}
                                        canManage={canManage && !isAnonymized}
                                    />
                                    <PanelHeading
                                        icon={FileText}
                                        title="Details"
                                        description={
                                            formOptions
                                                ? 'Contact, identity, personal details and address. Save changes to keep them.'
                                                : 'Contact, identity, personal details and address.'
                                        }
                                    />
                                    {formOptions ? (
                                        <GuestForm
                                            key={guestFormKey(guest)}
                                            guest={guest}
                                            canViewDocuments={canViewDocuments}
                                            documents={documents}
                                            alsoUpdates={alsoUpdates}
                                            identityTypes={
                                                documentFormOptions?.types ?? []
                                            }
                                            {...formOptions}
                                        />
                                    ) : (
                                        <div className="flex flex-col gap-5">
                                            {canViewDocuments &&
                                                !isAnonymized && (
                                                    <GuestIdentityFields
                                                        guestId={guest.id}
                                                        document={documents[0]}
                                                        values={emptyGuestIdentity(
                                                            guest.nationalityCode,
                                                            documents[0],
                                                        )}
                                                        types={documents.map(
                                                            (document) => ({
                                                                value: document.type,
                                                                label: document.typeLabel,
                                                            }),
                                                        )}
                                                        disabled
                                                        onChange={() =>
                                                            undefined
                                                        }
                                                    />
                                                )}
                                            <Details guest={guest} />
                                        </div>
                                    )}
                                    <PossibleDuplicates
                                        guest={guest}
                                        duplicates={duplicates}
                                        canMerge={canMerge}
                                    />
                                </div>
                            )}
                        </>
                    </Workspace>
                </TabLinks>
            </div>
        </>
    );
}

GuestShow.layout = (props: {
    guest: Guest;
    tab: Tab;
    canViewDocuments: boolean;
}) => ({
    variant: 'fixed',
    breadcrumbs: withTabCrumb(
        [
            { title: 'Guests', href: index() },
            {
                title: props.guest.fullName,
                href: show({ guest: props.guest.id }),
            },
        ],
        guestTabs(props.guest, props.canViewDocuments),
        props.tab,
    ),
});
