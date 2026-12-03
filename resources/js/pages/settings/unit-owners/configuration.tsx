import { Head, router } from '@inertiajs/react';
import { Eye } from 'lucide-react';
import { useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { TabLinks } from '@/components/pms/tab-links';
import { StatementSettingsCard } from '@/components/pms/unit-owners/statement-settings-card';
import {
    ownerTabs,
    ownerBreadcrumbs,
} from '@/components/pms/unit-owners/owner-tabs';
import { Switch } from '@/components/ui/switch';
import { Spinner } from '@/components/ui/spinner';
import { update as updateAmounts } from '@/routes/settings/unit-owners/amounts';

export default function Configuration({
    showAmounts,
    settings,
    revenueBases,
}: {
    showAmounts: boolean;
    settings: App.Data.OwnerStatements.StatementSettingsData;
    revenueBases: EnumOption[];
}) {
    const [pendingAmounts, setPendingAmounts] = useState<boolean | null>(null);
    function saveAmounts(visible: boolean) {
        setPendingAmounts(visible);
        router.put(
            updateAmounts.url(),
            { show_amounts: visible },
            {
                only: ['showAmounts'],
                preserveScroll: true,
                onFinish: () => setPendingAmounts(null),
            },
        );
    }

    return (
        <div className="flex flex-1 flex-col gap-4 p-4">
            <Head title="Unit owner configuration" />
            <PageHeader
                title="Unit owners"
                description="Manage unit ownership, portal access and statement settings."
            />
            <TabLinks
                tabs={ownerTabs()}
                activeTab="configuration"
                className="gap-5"
                panelWidth="full"
                panelClassName="max-w-3xl"
            >
                <div className="grid gap-4">
                    <section className="grid min-w-0 gap-3 rounded-xl border bg-card p-1.5">
                        <PanelHeading icon={Eye} title="Owner portal" />
                        <div className="mx-2 mb-2 flex items-center gap-4 rounded-lg bg-muted/40 px-3 py-3">
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <label
                                    htmlFor="unit-owner-show-amounts"
                                    className="text-sm font-medium"
                                >
                                    Show room amounts to unit owners
                                </label>
                                <p
                                    id="unit-owner-amounts-description"
                                    className="text-sm text-muted-foreground"
                                >
                                    Room revenue before tax and fees. Not a
                                    payout.
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                {pendingAmounts !== null && (
                                    <Spinner aria-label="Saving amounts visibility" />
                                )}
                                <Switch
                                    id="unit-owner-show-amounts"
                                    aria-describedby="unit-owner-amounts-description"
                                    checked={pendingAmounts ?? showAmounts}
                                    disabled={pendingAmounts !== null}
                                    onCheckedChange={saveAmounts}
                                />
                            </div>
                        </div>
                    </section>
                    <StatementSettingsCard
                        settings={settings}
                        revenueBases={revenueBases}
                    />
                </div>
            </TabLinks>
        </div>
    );
}
Configuration.layout = { breadcrumbs: ownerBreadcrumbs('configuration') };
