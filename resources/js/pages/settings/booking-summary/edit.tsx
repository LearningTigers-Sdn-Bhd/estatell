import { Head } from '@inertiajs/react';
import { Eye, List, SlidersHorizontal } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { AutoSaveStatus } from '@/components/pms/settings/auto-save-status';
import { DocumentSamplePreview } from '@/components/pms/settings/document-sample-preview';
import {
    BankAccountsField,
    DocumentSwitchList,
} from '@/components/pms/settings/document-switches';
import type { DocumentSwitchOption } from '@/components/pms/settings/document-switches';
import type { EnumOption } from '@/components/pms/enum-select';
import type { FontStyleOption } from '@/components/pms/settings/print-general-form';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Workspace } from '@/components/pms/workspace';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldLabel,
    FieldLegend,
    FieldSet,
    FieldTitle,
} from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { useAutoSave } from '@/hooks/use-auto-save';
import {
    details,
    general,
    sample,
    update,
} from '@/routes/settings/booking-summary';

type Settings = App.Data.Property.BookingSummarySettingsData;
type Tab = 'general' | 'details';
type SwitchKey = Exclude<keyof Settings, 'title'>;
/** A title from `BookingSummaryTitle::options()`. */
type TitleOption = EnumOption & { description: string };

const billToSwitches: DocumentSwitchOption<SwitchKey>[] = [
    {
        key: 'showBillToAddress',
        label: 'Bill-to address',
        description:
            "Prints the company's billing address, or the booker's address, under Bill to.",
    },
    {
        key: 'showCompanyTaxNumbers',
        label: 'Company tax numbers',
        description:
            'Prints the registration number, TIN and SST number under Bill to when a company pays.',
    },
];

const generalSwitches: DocumentSwitchOption<SwitchKey>[] = [
    {
        key: 'showCancellationPolicy',
        label: 'Cancellation policy',
        description:
            'Prints the cancellation and no-show policy texts at the end.',
    },
    {
        key: 'showPaymentDetails',
        label: 'Payment details',
        description:
            'Prints the bank accounts and the payment notes from Printing. Left out of the print without prices.',
    },
];

const lineSwitches: DocumentSwitchOption<SwitchKey>[] = [
    {
        key: 'showUnitOnLines',
        label: 'Room and guest on lines',
        description:
            'Groups charges under the room and guest. Off: one list by date with a Room column.',
    },
    {
        key: 'nightlyBreakdown',
        label: 'Nightly breakdown',
        description: 'One row per night instead of "3 nights × 250.00".',
    },
    {
        key: 'taxBreakdown',
        label: 'Tax breakdown',
        description: 'Shows each tax on its own line instead of one tax total.',
    },
    {
        key: 'showAmountInWords',
        label: 'Amount in words',
        description: 'Prints the balance due in English words.',
    },
];

const tabSwitches: Record<Tab, SwitchKey[]> = {
    general: [
        'showBillToAddress',
        'showCompanyTaxNumbers',
        'showCancellationPolicy',
        'showPaymentDetails',
    ],
    details: [
        'showUnitOnLines',
        'nightlyBreakdown',
        'taxBreakdown',
        'showAmountInWords',
    ],
};

const snake = (key: string) =>
    key.replace(/[A-Z]/g, (letter) => `_${letter.toLowerCase()}`);

/** Each tab sends only its own fields. */
const request = (tab: Tab) => (value: Settings) => ({
    url: update.url(),
    data: {
        ...(tab === 'general' ? { title: value.title } : {}),
        ...Object.fromEntries(
            tabSwitches[tab].map((key) => [snake(key), value[key]]),
        ),
    },
});

/** The Booking summary tabs, for the tab bar and the breadcrumbs. */
function bookingSummaryTabs(): TabLink[] {
    return [
        {
            value: 'general',
            label: 'General',
            icon: SlidersHorizontal,
            href: general(),
        },
        {
            value: 'details',
            label: 'Details',
            icon: List,
            href: details(),
        },
    ];
}

/** The heading of each tab's main panel. */
const tabHeadings: Record<
    Tab,
    { icon: LucideIcon; title: string; description: string }
> = {
    general: {
        icon: SlidersHorizontal,
        title: 'General',
        description: 'The title, and the sections printed after the charges.',
    },
    details: {
        icon: List,
        title: 'Details',
        description: 'How the charge lines print.',
    },
};

/**
 * Settings › Booking summary. What the booking summary of a reservation or an event shows. Each tab is its own URL,
 * in a fixed-height `Workspace` with the live preview in a 28rem right rail. Every change saves by itself.
 */
export default function BookingSummarySettings({
    tab,
    settings,
    print,
    propertyName,
    bankAccounts,
    fonts,
    titles,
}: {
    tab: Tab;
    settings: Settings;
    print: App.Data.Property.PrintSettingsData;
    propertyName: string;
    bankAccounts: string[];
    fonts: FontStyleOption[];
    /** Both tabs: the preview prints the chosen title. */
    titles: TitleOption[];
}) {
    const form = useAutoSave(settings, request(tab));
    const toggle = (key: SwitchKey, checked: boolean) =>
        form.change({ ...form.value, [key]: checked });
    const titleLabel =
        titles.find((option) => option.value === form.value.title)?.label ??
        'Booking summary';

    return (
        <>
            <Head title="Booking summary" />
            <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
                <PageHeader
                    title="Booking summary"
                    description="The proforma of a reservation or an event: every charge, the payments and the balance due. Not a tax invoice."
                />
                <TabLinks
                    activeTab={tab}
                    tabs={bookingSummaryTabs()}
                    triggerClassName="md:min-w-0"
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
                >
                    <Workspace
                        asideLabel="Preview"
                        asideWidth="wide"
                        aside={
                            <section className="flex flex-col gap-4">
                                <PanelHeading
                                    icon={Eye}
                                    title="Preview"
                                    description="A sample booking summary with your settings."
                                />
                                <DocumentSamplePreview
                                    title={titleLabel}
                                    look={print}
                                    settings={form.value}
                                    fonts={fonts}
                                    propertyName={propertyName}
                                    showCancellationPolicy={
                                        form.value.showCancellationPolicy
                                    }
                                    bankAccounts={
                                        form.value.showPaymentDetails
                                            ? bankAccounts
                                            : []
                                    }
                                    paymentNotes={
                                        form.value.showPaymentDetails
                                            ? print.bankDetails
                                            : null
                                    }
                                    billToLines={[
                                        ...(form.value.showBillToAddress
                                            ? [
                                                  'Level 5, Menara Acme',
                                                  '88000 Kota Kinabalu Sabah',
                                                  'Malaysia',
                                              ]
                                            : []),
                                        ...(form.value.showCompanyTaxNumbers
                                            ? ['SST no. W10-1808-32000123']
                                            : []),
                                    ]}
                                    sampleHref={sample.url()}
                                />
                            </section>
                        }
                    >
                        <section className="flex flex-col gap-5 pb-6">
                            <PanelHeading
                                {...tabHeadings[tab]}
                                actions={
                                    <AutoSaveStatus saving={form.saving} />
                                }
                            />
                            {tab === 'general' ? (
                                <div className="flex flex-col gap-6">
                                    <FieldSet>
                                        <FieldLegend variant="label">
                                            Title
                                        </FieldLegend>
                                        <FieldDescription>
                                            "Not a tax invoice" always prints
                                            under the title. The print menu and
                                            the file name follow it.
                                        </FieldDescription>
                                        <RadioGroup
                                            value={form.value.title}
                                            onValueChange={(title) =>
                                                form.change({
                                                    ...form.value,
                                                    title: title as Settings['title'],
                                                })
                                            }
                                            className="grid gap-3 sm:grid-cols-3"
                                        >
                                            {titles.map((option) => (
                                                <FieldLabel
                                                    key={option.value}
                                                    htmlFor={`title-${option.value}`}
                                                >
                                                    <Field orientation="horizontal">
                                                        <RadioGroupItem
                                                            id={`title-${option.value}`}
                                                            value={option.value}
                                                        />
                                                        <FieldContent>
                                                            <FieldTitle>
                                                                {option.label}
                                                            </FieldTitle>
                                                            <FieldDescription>
                                                                {
                                                                    option.description
                                                                }
                                                            </FieldDescription>
                                                        </FieldContent>
                                                    </Field>
                                                </FieldLabel>
                                            ))}
                                        </RadioGroup>
                                    </FieldSet>
                                    <DocumentSwitchList
                                        legend="Bill to"
                                        options={billToSwitches}
                                        value={form.value}
                                        onToggle={toggle}
                                    />
                                    <DocumentSwitchList
                                        legend="Sections"
                                        options={generalSwitches}
                                        value={form.value}
                                        onToggle={toggle}
                                    />
                                    <BankAccountsField
                                        bankAccounts={bankAccounts}
                                        description="The available accounts print under Payment details."
                                    />
                                </div>
                            ) : (
                                <DocumentSwitchList
                                    legend="Lines"
                                    options={lineSwitches}
                                    value={form.value}
                                    onToggle={toggle}
                                />
                            )}
                        </section>
                    </Workspace>
                </TabLinks>
            </div>
        </>
    );
}

BookingSummarySettings.layout = (props: { tab: Tab }) => ({
    variant: 'fixed',
    breadcrumbs: withTabCrumb(
        [{ title: 'Booking summary', href: general() }],
        bookingSummaryTabs(),
        props.tab,
    ),
});
