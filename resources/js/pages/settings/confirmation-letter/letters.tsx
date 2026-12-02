import { Head } from '@inertiajs/react';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { RegistrationCardTermsList } from '@/components/pms/registration-card/registration-card-terms-list';
import {
    confirmationLetterBreadcrumbs,
    confirmationLetterTabs,
} from '@/components/pms/settings/confirmation-letter-tabs';
import { TabLinks } from '@/components/pms/tab-links';

/**
 * Settings › Confirmation letter › Letters: the letter texts, built on the terms engine. Each row opens its own
 * editor page. See docs/12-reservations/17-confirmation-letter.md.
 */
export default function ConfirmationLetterLetters({
    documents,
    presets,
    defaultPreset,
}: {
    documents: App.Data.Registration.TermsDocumentData[];
    presets: EnumOption[];
    defaultPreset: string;
}) {
    return (
        <>
            <Head title="Confirmation letter" />
            <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
                <PageHeader
                    title="Confirmation letter"
                    description="The letter that confirms a stay to the guest, in their language."
                />
                <TabLinks
                    activeTab="letters"
                    tabs={confirmationLetterTabs()}
                    triggerClassName="md:min-w-0"
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
                >
                    <RegistrationCardTermsList
                        kind="confirmation_letter"
                        documents={documents}
                        presets={presets}
                        defaultPreset={defaultPreset}
                    />
                </TabLinks>
            </div>
        </>
    );
}

ConfirmationLetterLetters.layout = () => ({
    variant: 'fixed',
    breadcrumbs: confirmationLetterBreadcrumbs('letters'),
});
