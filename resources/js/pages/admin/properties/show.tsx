import { Form, Head, Link } from '@inertiajs/react';
import {
    Cable,
    Hourglass,
    Info,
    Mail,
    MessagesSquare,
    Percent,
    Sparkles,
    Store,
    ToggleRight,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { PropertyChannelManagerPrice } from '@/components/pms/commissions/channel-manager-prices';
import { PropertyCommissions } from '@/components/pms/commissions/property-commissions';
import { store as storeChannelManagerPrice } from '@/routes/admin/properties/commissions/channel-manager-prices';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { PropertyAiRules } from '@/components/pms/ai-templates/property-ai-rules';
import { PropertyChatApi } from '@/components/pms/properties/property-chat-api';
import { PropertyEmails } from '@/components/pms/properties/property-emails';
import { MovePropertyPartner } from '@/components/pms/properties/move-property-partner';
import {
    ChannelSectionList,
    PropertyChannels,
    useChannelSection,
} from '@/components/pms/properties/property-channels';
import { PropertyFeatures } from '@/components/pms/properties/property-features';
import { PropertyProduct as PropertyProductPicker } from '@/components/pms/properties/property-product';
import { PropertyOtaLists } from '@/components/pms/properties/property-ota-lists';
import { PropertyOverview } from '@/components/pms/properties/property-overview';
import { PropertyStaff } from '@/components/pms/properties/property-staff';
import { PropertySummary } from '@/components/pms/properties/property-summary';
import { StatusBadge } from '@/components/pms/status-badge';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Workspace } from '@/components/pms/workspace';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes/admin';
import { show as goLive } from '@/routes/admin/properties/go-live';
import { show as viewAs } from '@/routes/view-as';
import {
    aiRules as aiRulesTab,
    channels as channelsTab,
    chatApi as chatApiTab,
    commissions as commissionsTab,
    emails as emailsTab,
    features as featuresTab,
    index,
    otaLists as otaListsTab,
    reactivate,
    show,
    staff as staffTab,
    suspend,
} from '@/routes/admin/properties';

type Property = App.Data.Platform.AdminPropertyData;
type PropertyFeature = App.Data.Platform.PropertyFeatureData;
type StaffMember = App.Data.Platform.AdminPropertyStaffData;
type OtaListRow = App.Data.Platform.AdminOtaListRowData;
type Channel = App.Data.Channels.ChannelTabData;
type ChatApi = App.Data.AiAssistant.ChatApiTabData;
type Tab =
    | 'overview'
    | 'staff'
    | 'features'
    | 'ota-lists'
    | 'channels'
    | 'commissions'
    | 'chat-api'
    | 'ai-rules'
    | 'emails';

/**
 * The tabs of the property page. Channels shows only when the channel manager is on, and Chat API only while the AI
 * assistant and its Chat API switch are on, and AI rules only while the AI assistant is on.
 */
function propertyTabs(
    property: Property,
    channelManagerOn: boolean,
    chatApiOn: boolean,
    aiRulesOn: boolean,
): TabLink[] {
    return [
        {
            value: 'overview',
            label: 'Overview',
            icon: Info,
            href: show(property.code),
        },
        {
            value: 'staff',
            label: `Staff (${property.staffCount})`,
            title: 'Staff',
            icon: Users,
            href: staffTab(property.code),
        },
        {
            value: 'features',
            label: 'Features',
            icon: ToggleRight,
            href: featuresTab(property.code),
        },
        {
            value: 'ota-lists',
            label: 'OTA lists',
            icon: Store,
            href: otaListsTab(property.code),
        },
        ...(channelManagerOn
            ? [
                  {
                      value: 'channels' as const,
                      label: 'Channels',
                      icon: Cable,
                      href: channelsTab(property.code),
                  },
              ]
            : []),
        {
            value: 'commissions',
            label: 'Commissions',
            icon: Percent,
            href: commissionsTab(property.code),
        },
        {
            value: 'emails',
            label: 'Emails',
            icon: Mail,
            href: emailsTab(property.code),
        },
        ...(chatApiOn
            ? [
                  {
                      value: 'chat-api' as const,
                      label: 'Chat API',
                      icon: MessagesSquare,
                      href: chatApiTab(property.code),
                  },
              ]
            : []),
        ...(aiRulesOn
            ? [
                  {
                      value: 'ai-rules' as const,
                      label: 'AI rules',
                      icon: Sparkles,
                      href: aiRulesTab(property.code),
                  },
              ]
            : []),
    ];
}

export default function PropertyShow({
    property,
    tab,
    staff = [],
    features = [],
    bookingEngineMode,
    aiAssistant,
    otaLists = [],
    otaChannels = [],
    channel,
    channelManagerOn,
    chatApi,
    chatApiOn,
    aiRules,
    aiRulesOn,
    partnerOptions,
    commissionServices = [],
    commissionHistory = [],
    channelManagerOnly,
    product,
    products = [],
    overview,
    emailCounts,
}: {
    property: Property;
    tab: Tab;
    staff?: StaffMember[];
    features?: PropertyFeature[];
    bookingEngineMode?: App.Data.Platform.BookingEngineModeData;
    aiAssistant?: App.Data.AiAssistant.AiAssistantAdminData;
    otaLists?: OtaListRow[];
    otaChannels?: App.Data.Onboarding.OnboardingOtaChannelData[];
    channel?: Channel;
    channelManagerOn: boolean;
    chatApi?: ChatApi;
    chatApiOn: boolean;
    aiRules?: App.Data.AiAssistant.PropertyAiRulesData;
    aiRulesOn: boolean;
    partnerOptions: EnumOption[];
    commissionServices?: App.Data.Commissions.PropertyCommissionServiceData[];
    commissionHistory?: App.Data.Commissions.PropertyCommissionPeriodData[];
    channelManagerOnly?: App.Data.Commissions.ChannelManagerOnlySummaryData | null;
    product?: string;
    products?: { value: string; label: string; description: string }[];
    overview?: App.Data.Platform.AdminPropertyOverviewData;
    emailCounts?: App.Data.Platform.AdminGuestEmailCountsData;
}) {
    const [suspendOpen, setSuspendOpen] = useState(false);
    const [channelSection, setChannelSection] = useChannelSection();

    return (
        <>
            <Head title={property.name} />

            <div
                scroll-region=""
                className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 lg:overflow-hidden"
            >
                <PageHeader
                    title={property.name}
                    back={{ href: index(), label: 'Properties' }}
                    badge={<StatusBadge status={property.status} />}
                    actions={
                        <>
                            <Link
                                href={viewAs(property.code)}
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
                            >
                                View as
                            </Link>
                            <MovePropertyPartner
                                property={property}
                                partnerOptions={partnerOptions}
                            />
                            {property.status.value === 'suspended' ? (
                                <Form
                                    {...reactivate.form(property.code)}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            focusableWhenDisabled
                                        >
                                            {processing && (
                                                <Spinner data-icon="inline-start" />
                                            )}
                                            Reactivate property
                                        </Button>
                                    )}
                                </Form>
                            ) : (
                                <AlertDialog
                                    open={suspendOpen}
                                    onOpenChange={setSuspendOpen}
                                >
                                    <AlertDialogTrigger
                                        render={
                                            <Button variant="destructive" />
                                        }
                                    >
                                        Suspend property
                                    </AlertDialogTrigger>
                                    <AlertDialogContent>
                                        <AlertDialogHeader>
                                            <AlertDialogTitle>
                                                Suspend {property.name}?
                                            </AlertDialogTitle>
                                            <AlertDialogDescription>
                                                Staff will see a suspension
                                                notice and cannot use property
                                                pages until this property is
                                                reactivated.
                                            </AlertDialogDescription>
                                        </AlertDialogHeader>
                                        <Form
                                            {...suspend.form(property.code)}
                                            options={{ preserveScroll: true }}
                                            onSuccess={() =>
                                                setSuspendOpen(false)
                                            }
                                        >
                                            {({ processing }) => (
                                                <AlertDialogFooter>
                                                    <AlertDialogCancel>
                                                        Cancel
                                                    </AlertDialogCancel>
                                                    <Button
                                                        type="submit"
                                                        variant="destructive"
                                                        disabled={processing}
                                                        focusableWhenDisabled
                                                    >
                                                        {processing && (
                                                            <Spinner data-icon="inline-start" />
                                                        )}
                                                        Suspend property
                                                    </Button>
                                                </AlertDialogFooter>
                                            )}
                                        </Form>
                                    </AlertDialogContent>
                                </AlertDialog>
                            )}
                        </>
                    }
                />

                {property.status.value === 'pending_approval' && (
                    <Alert>
                        <Hourglass />
                        <AlertTitle>Waiting for approval</AlertTitle>
                        <AlertDescription className="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <span>
                                The owner sent this property for go-live review.
                            </span>
                            <Link
                                href={goLive(property.code)}
                                className={buttonVariants({
                                    variant: 'outline',
                                    size: 'sm',
                                })}
                            >
                                Review
                            </Link>
                        </AlertDescription>
                    </Alert>
                )}

                <TabLinks
                    activeTab={tab}
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
                    tabs={propertyTabs(
                        property,
                        channelManagerOn,
                        chatApiOn,
                        aiRulesOn,
                    )}
                >
                    <Workspace
                        list={
                            tab === 'channels' && channel ? (
                                <ChannelSectionList
                                    channel={channel}
                                    section={channelSection}
                                    onSectionChange={setChannelSection}
                                />
                            ) : undefined
                        }
                        hideAside={tab === 'ai-rules'}
                        asideLabel="Property summary"
                        aside={
                            <PropertySummary
                                property={property}
                                showPartner
                                canEditDocumentPrefix
                            />
                        }
                    >
                        {tab === 'overview' && (
                            <PropertyOverview
                                property={property}
                                overview={overview}
                            />
                        )}
                        {tab === 'staff' && (
                            <PropertyStaff code={property.code} staff={staff} />
                        )}
                        {tab === 'features' && product && (
                            <PropertyProductPicker
                                code={property.code}
                                product={product}
                                products={products}
                            />
                        )}
                        {tab === 'features' && (
                            <PropertyFeatures
                                code={property.code}
                                features={features}
                                bookingEngineMode={bookingEngineMode}
                                aiAssistant={aiAssistant}
                            />
                        )}
                        {tab === 'ota-lists' && (
                            <PropertyOtaLists
                                code={property.code}
                                rows={otaLists}
                                channels={otaChannels}
                            />
                        )}
                        {tab === 'commissions' && (
                            <div className="flex flex-col gap-8">
                                {channelManagerOnly && (
                                    <PropertyChannelManagerPrice
                                        summary={channelManagerOnly}
                                        url={storeChannelManagerPrice.url(
                                            property.code,
                                        )}
                                    />
                                )}
                                <PropertyCommissions
                                    code={property.code}
                                    services={commissionServices}
                                    history={commissionHistory}
                                />
                            </div>
                        )}
                        {tab === 'emails' && emailCounts && (
                            <PropertyEmails counts={emailCounts} />
                        )}
                        {tab === 'chat-api' && chatApi && (
                            <PropertyChatApi
                                code={property.code}
                                chatApi={chatApi}
                            />
                        )}
                        {tab === 'ai-rules' && aiRules && (
                            <PropertyAiRules
                                aiRules={aiRules}
                                code={property.code}
                                propertyName={property.name}
                            />
                        )}
                        {tab === 'channels' && channel && (
                            <PropertyChannels
                                code={property.code}
                                channel={channel}
                                section={channelSection}
                                onSectionChange={setChannelSection}
                            />
                        )}
                    </Workspace>
                </TabLinks>
            </div>
        </>
    );
}

PropertyShow.layout = (props: {
    property: Property;
    tab: Tab;
    channelManagerOn: boolean;
    chatApiOn: boolean;
    aiRulesOn: boolean;
}) => ({
    variant: 'fixed' as const,
    breadcrumbs: withTabCrumb(
        [
            { title: 'Admin', href: dashboard() },
            { title: 'Properties', href: index() },
            { title: props.property.name, href: show(props.property.code) },
        ],
        propertyTabs(
            props.property,
            props.channelManagerOn,
            props.chatApiOn,
            props.aiRulesOn,
        ),
        props.tab,
    ),
});
