import { Head, router } from '@inertiajs/react';
import { Plus, Receipt } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import {
    ArchivePropertyCostDialog,
    StopPropertyCostDialog,
} from '@/components/pms/property-costs/property-cost-dialogs';
import { PropertyCostDashboard } from '@/components/pms/property-costs/property-cost-dashboard';
import { PropertyCostForm } from '@/components/pms/property-costs/property-cost-form';
import type { CostOptions } from '@/components/pms/property-costs/property-cost-form';
import { PropertyCostTable } from '@/components/pms/property-costs/property-cost-table';
import type { CostAction } from '@/components/pms/property-costs/property-cost-table';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/finance/property-costs';

type Cost = App.Data.OwnerStatements.PropertyCostRowData;
type Overlay =
    | { kind: 'edit'; cost: Cost | null }
    | { kind: 'stop' | 'archive'; cost: Cost };

type Props = CostOptions & {
    costs: Cost[];
    summary: App.Data.OwnerStatements.PropertyCostSummaryData;
    rooms: App.Data.OwnerStatements.OwnerStatementRoomOptionData[];
    currency: App.Data.Property.CurrencyData | null;
    canManage: boolean;
    canManageCategories: boolean;
    month: string | null;
    months: EnumOption[];
    currentMonth: string;
};

export default function PropertyCostsIndex({
    costs,
    summary,
    rooms,
    currency,
    canManage,
    canManageCategories,
    month,
    months,
    currentMonth,
    categories,
    recurrences,
    scopes,
    allocations,
}: Props) {
    const [overlay, setOverlay] = useState<Overlay | null>(null);
    const options = { categories, recurrences, scopes, allocations };
    const close = () => setOverlay(null);

    function changeMonth(value: string) {
        router.get(
            index.url(undefined, { query: value ? { month: value } : {} }),
            {},
            {
                only: ['month', 'months', 'costs', 'summary'],
                preserveState: true,
                preserveScroll: true,
            },
        );
    }

    function openAction(kind: CostAction, cost: Cost) {
        setOverlay({ kind, cost });
    }

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
            <Head title="Property costs" />
            <PageHeader
                title="Property costs"
                actions={
                    canManage && (
                        <Button
                            onClick={() =>
                                setOverlay({ kind: 'edit', cost: null })
                            }
                        >
                            <Plus data-icon="inline-start" />
                            Add cost
                        </Button>
                    )
                }
            />
            <EnumSelect
                options={months}
                value={month ?? ''}
                allLabel="All"
                aria-label="Filter costs by month"
                className="w-44"
                onValueChange={changeMonth}
            />
            <PropertyCostDashboard
                summary={summary}
                currency={currency}
                onSelectMonth={changeMonth}
            />
            {costs.length > 0 ? (
                <PropertyCostTable
                    costs={costs}
                    currency={currency}
                    options={options}
                    onAction={canManage ? openAction : undefined}
                />
            ) : (
                <EmptyState
                    icon={Receipt}
                    title={
                        month
                            ? 'No property costs for this month'
                            : 'No property costs yet'
                    }
                    description={
                        month
                            ? undefined
                            : 'Record cleaning, utilities or repairs to share them across your units.'
                    }
                />
            )}
            {overlay?.kind === 'edit' && (
                <PropertyCostForm
                    canManageCategories={canManageCategories}
                    cost={overlay.cost}
                    rooms={rooms}
                    options={options}
                    month={month ?? currentMonth}
                    currentMonth={currentMonth}
                    currencyCode={currency?.code}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'stop' && (
                <StopPropertyCostDialog
                    cost={overlay.cost}
                    month={
                        overlay.cost.endsOn?.slice(0, 7) ??
                        month ??
                        currentMonth
                    }
                    onClose={close}
                />
            )}
            {overlay?.kind === 'archive' && (
                <ArchivePropertyCostDialog
                    cost={overlay.cost}
                    onClose={close}
                />
            )}
        </div>
    );
}

PropertyCostsIndex.layout = {
    breadcrumbs: [{ title: 'Property costs', href: index() }],
};
