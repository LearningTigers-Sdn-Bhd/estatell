import { Head, router } from '@inertiajs/react';
import { Eye, ReceiptText } from 'lucide-react';
import { useRef, useState } from 'react';
import { AutoSaveStatus } from '@/components/pms/auto-save-status';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { CostCategories } from '@/components/pms/unit-owners/cost-categories';
import { StatementExample } from '@/components/pms/unit-owners/statement-example';
import { StatementSettingsFields } from '@/components/pms/unit-owners/statement-settings-fields';
import type { SaveSetting } from '@/components/pms/unit-owners/statement-settings-fields';
import { Workspace } from '@/components/pms/workspace';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldLabel,
} from '@/components/ui/field';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { configuration } from '@/routes/settings/unit-owners';
import { update as updateAmounts } from '@/routes/settings/unit-owners/amounts';

/**
 * Owners › Configuration. The statement and portal settings and the cost categories, with an example split in the right rail. Every
 * setting saves by itself.
 */
export default function Configuration({
    showAmounts,
    settings,
    revenueBases,
    costCategories,
    builtInCostCategories,
    currency,
}: {
    showAmounts: boolean;
    settings: App.Data.OwnerStatements.StatementSettingsData;
    revenueBases: EnumOption[];
    costCategories: App.Data.OwnerStatements.CostCategoryRowData[];
    builtInCostCategories: EnumOption[];
    currency: App.Data.Property.CurrencyData | null;
}) {
    const [pendingAmounts, setPendingAmounts] = useState<boolean | null>(null);
    const [pendingSaves, setPendingSaves] = useState(0);
    const saves = useRef(Promise.resolve());

    const save: SaveSetting = (url, data, { onError, onFinish }) => {
        setPendingSaves((count) => count + 1);
        // A blur and the next click can save together. Refresh settings in write order.
        saves.current = saves.current.then(
            () =>
                new Promise<void>((resolve) => {
                    router.put(url, data, {
                        async: true,
                        only: ['settings', 'showAmounts'],
                        preserveScroll: true,
                        onError,
                        onFinish: () => {
                            setPendingSaves((count) => count - 1);
                            onFinish();
                            resolve();
                        },
                    });
                }),
        );
    };

    function saveAmounts(visible: boolean) {
        setPendingAmounts(visible);
        save(
            updateAmounts.url(),
            { show_amounts: visible },
            { onFinish: () => setPendingAmounts(null) },
        );
    }

    return (
        <>
            <Head title="Unit owner configuration" />
            <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
                <PageHeader
                    title="Unit owner configuration"
                    description="How statements split the revenue, and what owners see in their portal."
                />
                <Workspace
                    asideLabel="How it splits"
                    asideWidth="wide"
                    aside={
                        <StatementExample
                            settings={settings}
                            currency={currency}
                        />
                    }
                >
                    <div className="flex flex-col gap-6 pb-6">
                        <section className="flex flex-col gap-5">
                            <PanelHeading
                                icon={ReceiptText}
                                title="Owner statements"
                                description="How the monthly statement is worked out."
                                actions={
                                    <AutoSaveStatus saving={pendingSaves > 0} />
                                }
                            />
                            <StatementSettingsFields
                                settings={settings}
                                revenueBases={revenueBases}
                                save={save}
                            />
                        </section>
                        <Separator />
                        <CostCategories
                            categories={costCategories}
                            builtIn={builtInCostCategories}
                        />
                        <Separator />
                        <section className="flex flex-col gap-5">
                            <PanelHeading
                                icon={Eye}
                                title="Owner portal"
                                description="What owners see when they sign in."
                            />
                            <div className="px-2">
                                <Field
                                    orientation="horizontal"
                                    className="rounded-xl border p-3"
                                >
                                    <FieldContent>
                                        <FieldLabel htmlFor="unit-owner-show-amounts">
                                            Show room amounts to unit owners
                                        </FieldLabel>
                                        <FieldDescription id="unit-owner-amounts-description">
                                            Room revenue before tax and fees.
                                            Not a payout.
                                        </FieldDescription>
                                    </FieldContent>
                                    <Switch
                                        id="unit-owner-show-amounts"
                                        aria-describedby="unit-owner-amounts-description"
                                        checked={pendingAmounts ?? showAmounts}
                                        disabled={pendingAmounts !== null}
                                        onCheckedChange={saveAmounts}
                                    />
                                </Field>
                            </div>
                        </section>
                    </div>
                </Workspace>
            </div>
        </>
    );
}

Configuration.layout = {
    variant: 'fixed',
    breadcrumbs: [{ title: 'Configuration', href: configuration() }],
};
