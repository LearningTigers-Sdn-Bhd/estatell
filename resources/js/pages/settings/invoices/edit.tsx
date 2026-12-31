import { Head } from '@inertiajs/react';
import { Eye, Receipt } from 'lucide-react';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { AutoSaveStatus } from '@/components/pms/auto-save-status';
import type { DocumentSampleProps } from '@/components/pms/settings/document-sample-preview';
import { DocumentSamplePreview } from '@/components/pms/settings/document-sample-preview';
import {
    BankAccountsField,
    DocumentSwitchList,
} from '@/components/pms/settings/document-switches';
import type { DocumentSwitchOption } from '@/components/pms/settings/document-switches';
import { Workspace } from '@/components/pms/workspace';
import { useAutoSave } from '@/hooks/use-auto-save';
import { edit, sample, update } from '@/routes/settings/invoices';

type Settings = App.Data.Property.PrintSettingsData;
type SwitchKey =
    | 'showUnitOnLines'
    | 'nightlyBreakdown'
    | 'taxBreakdown'
    | 'showAmountInWords'
    | 'showSignatureLines'
    | 'combinePriceParts';

const lineSwitches: DocumentSwitchOption<SwitchKey>[] = [
    {
        key: 'showUnitOnLines',
        label: 'Room and guest on lines',
        description:
            'Groups charges under the room and guest. Off: one list by date with a Room column, and a Rooms block names the guests.',
    },
    {
        key: 'nightlyBreakdown',
        label: 'Nightly breakdown',
        description: 'One row per night instead of "3 nights × 250.00".',
    },
    {
        key: 'taxBreakdown',
        label: 'Tax breakdown',
        description:
            'Shows each tax on its own line instead of one tax total. The tax registration number always prints.',
    },
    {
        key: 'showAmountInWords',
        label: 'Amount in words',
        description: 'Prints the total in English words.',
    },
    {
        key: 'combinePriceParts',
        label: 'Combine package parts',
        description:
            'Prints the parts of a package price that have the same taxes on one line, on the booking summary too. Off: one line for each part.',
    },
];

const sectionSwitches: DocumentSwitchOption<SwitchKey>[] = [
    {
        key: 'showSignatureLines',
        label: 'Signature lines',
        description: 'Folio invoice only.',
    },
];

const request = (value: Settings) => ({
    url: update.url(),
    data: {
        show_unit_on_lines: value.showUnitOnLines,
        nightly_breakdown: value.nightlyBreakdown,
        tax_breakdown: value.taxBreakdown,
        show_amount_in_words: value.showAmountInWords,
        show_signature_lines: value.showSignatureLines,
        combine_price_parts: value.combinePriceParts,
    },
});

/**
 * Settings › Invoices. What the folio invoice and the AR invoice show. Their titles and legal fields are fixed. The
 * form sits in a fixed-height `Workspace` with the live preview in a 28rem right rail. Every change saves by itself.
 */
export default function InvoiceSettings({
    settings,
    bankAccounts,
    sampleDocument,
}: {
    settings: Settings;
    bankAccounts: string[];
    sampleDocument: DocumentSampleProps;
}) {
    const form = useAutoSave(settings, request);
    const toggle = (key: SwitchKey, checked: boolean) =>
        form.change({ ...form.value, [key]: checked });

    return (
        <>
            <Head title="Invoices" />
            <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
                <PageHeader
                    title="Invoices"
                    description="What the folio invoice and the AR invoice show. Their titles and legal details are fixed."
                />
                <Workspace
                    asideLabel="Preview"
                    asideWidth="wide"
                    aside={
                        <section className="flex flex-col gap-4">
                            <PanelHeading
                                icon={Eye}
                                title="Preview"
                                description="A sample invoice with your settings."
                            />
                            <DocumentSamplePreview
                                title="Invoice"
                                look={form.value}
                                settings={form.value}
                                sample={sampleDocument}
                                showCancellationPolicy={false}
                                bankAccounts={bankAccounts}
                                paymentNotes={form.value.bankDetails}
                                sampleHref={sample.url()}
                            />
                        </section>
                    }
                >
                    <section className="flex flex-col gap-5 pb-6">
                        <PanelHeading
                            icon={Receipt}
                            title="Invoices"
                            description="The lines and sections of the folio invoice and the AR invoice."
                            actions={<AutoSaveStatus saving={form.saving} />}
                        />
                        <div className="flex flex-col gap-6">
                            <DocumentSwitchList
                                legend="Lines"
                                options={lineSwitches}
                                value={form.value}
                                onToggle={toggle}
                            />
                            <DocumentSwitchList
                                legend="Sections"
                                options={sectionSwitches}
                                value={form.value}
                                onToggle={toggle}
                            />
                            <BankAccountsField
                                bankAccounts={bankAccounts}
                                description="The available accounts and the payment notes from Print configuration print under Payment details on the AR invoice."
                            />
                        </div>
                    </section>
                </Workspace>
            </div>
        </>
    );
}

InvoiceSettings.layout = {
    variant: 'fixed',
    breadcrumbs: [{ title: 'Invoices', href: edit() }],
};
