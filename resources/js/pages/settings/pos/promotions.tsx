import { BadgePercent, Pencil, Plus, Tag } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { MoneyText } from '@/components/pms/money-text';
import { PosPromotionForm } from '@/components/pms/pos/pos-promotion-form';
import type { PromotionRow } from '@/components/pms/pos/pos-promotion-form';
import {
    PosSettingsShell,
    posSettingsBreadcrumbs,
} from '@/components/pms/pos/pos-settings-tabs';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Props = {
    currency: App.Data.Property.CurrencyData | null;
    kinds: EnumOption[];
    outlets: EnumOption[];
    categories: EnumOption[];
    items: EnumOption[];
    promotions: PromotionRow[];
};

export default function PosPromotionsPage({
    currency,
    kinds,
    outlets,
    categories,
    items,
    promotions,
}: Props) {
    const [editing, setEditing] = useState<PromotionRow | 'new' | null>(null);
    const enabledCount = promotions.filter((promo) => promo.active).length;
    const rows = promotions.map((promo) => ({
        promo,
        details: (
            <div className="flex flex-wrap items-center gap-1.5">
                <StatusBadge
                    status={{
                        value: promo.kind,
                        label: promo.kindLabel,
                        tone: promo.kindTone,
                    }}
                />
                {promo.code && (
                    <Badge variant="outline" className="gap-1 font-mono">
                        <Tag aria-hidden />
                        {promo.code}
                    </Badge>
                )}
            </div>
        ),
        offer: (
            <div className="flex flex-col gap-0.5 tabular-nums">
                <span className="font-medium">
                    {promo.kind === 'bogo' ? (
                        `Buy ${promo.buyQuantity ?? 1}, get ${promo.getQuantity ?? 1} at ${Number(promo.discountValue)}% off`
                    ) : promo.discountType === 'percent' ? (
                        `${Number(promo.discountValue)}% off`
                    ) : (
                        <>
                            <MoneyText
                                amount={promo.discountValue}
                                currency={currency}
                            />{' '}
                            off
                        </>
                    )}
                </span>
                {promo.minSpend && (
                    <span className="text-xs text-muted-foreground">
                        Min. spend{' '}
                        <MoneyText
                            amount={promo.minSpend}
                            currency={currency}
                        />
                    </span>
                )}
                {promo.startTime && promo.endTime && (
                    <span className="text-xs text-muted-foreground">
                        {promo.startTime}–{promo.endTime}
                    </span>
                )}
            </div>
        ),
        usage:
            promo.usageLimit === null
                ? `${promo.usageCount} used`
                : `${promo.usageCount} of ${promo.usageLimit}`,
        status: (
            <StatusBadge
                status={{
                    value: promo.active ? 'active' : 'paused',
                    label: promo.active ? 'Enabled' : 'Paused',
                    tone: promo.active ? 'success' : 'neutral',
                }}
            />
        ),
        edit: (
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="max-md:min-h-11"
                aria-label={`Edit promotion ${promo.name}`}
                onClick={() => setEditing(promo)}
            >
                <Pencil data-icon="inline-start" aria-hidden />
                Edit
            </Button>
        ),
    }));

    return (
        <PosSettingsShell
            activeTab="promotions"
            actions={
                <Button
                    type="button"
                    className="max-sm:min-h-11"
                    onClick={() => setEditing('new')}
                >
                    <Plus data-icon="inline-start" aria-hidden />
                    Add promotion
                </Button>
            }
        >
            {rows.length === 0 ? (
                <div className="rounded-xl border bg-card p-6">
                    <EmptyState
                        icon={BadgePercent}
                        title="No promotions yet"
                        description="Add happy hour discounts, buy-one-get-one deals, spend-threshold offers, or coupon codes."
                        action={
                            <Button
                                type="button"
                                className="max-sm:min-h-11"
                                onClick={() => setEditing('new')}
                            >
                                <Plus data-icon="inline-start" aria-hidden />
                                Add your first promotion
                            </Button>
                        }
                    />
                </div>
            ) : (
                <div className="flex flex-col gap-4">
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {enabledCount} of {rows.length} enabled
                    </p>
                    <div className="overflow-hidden rounded-xl border bg-card">
                        <div className="hidden md:block">
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead scope="col">
                                            Promotion
                                        </TableHead>
                                        <TableHead scope="col">
                                            Outlet
                                        </TableHead>
                                        <TableHead scope="col">Offer</TableHead>
                                        <TableHead scope="col">Usage</TableHead>
                                        <TableHead scope="col">
                                            Status
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="w-28 text-right"
                                        >
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map(
                                        ({
                                            promo,
                                            details,
                                            offer,
                                            usage,
                                            status,
                                            edit,
                                        }) => (
                                            <TableRow key={promo.id}>
                                                <TableCell className="whitespace-normal">
                                                    <div className="flex flex-col gap-1">
                                                        <span className="font-medium wrap-break-word">
                                                            {promo.name}
                                                        </span>
                                                        {details}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    {promo.outletName}
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    {offer}
                                                </TableCell>
                                                <TableCell className="tabular-nums">
                                                    {usage}
                                                </TableCell>
                                                <TableCell>{status}</TableCell>
                                                <TableCell className="text-right">
                                                    {edit}
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )}
                                </TableBody>
                            </Table>
                        </div>
                        <ul className="divide-y md:hidden">
                            {rows.map(
                                ({
                                    promo,
                                    details,
                                    offer,
                                    usage,
                                    status,
                                    edit,
                                }) => (
                                    <li
                                        key={promo.id}
                                        className="flex flex-col gap-3 p-4"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="flex min-w-0 flex-col gap-1">
                                                <h2 className="text-sm font-medium wrap-break-word">
                                                    {promo.name}
                                                </h2>
                                                {details}
                                            </div>
                                            {status}
                                        </div>
                                        <dl className="grid grid-cols-2 gap-3 text-sm">
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    Outlet
                                                </dt>
                                                <dd>{promo.outletName}</dd>
                                            </div>
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    Usage
                                                </dt>
                                                <dd className="tabular-nums">
                                                    {usage}
                                                </dd>
                                            </div>
                                            <div className="col-span-2">
                                                <dt className="text-xs text-muted-foreground">
                                                    Offer
                                                </dt>
                                                <dd>{offer}</dd>
                                            </div>
                                        </dl>
                                        <div className="flex justify-end">
                                            {edit}
                                        </div>
                                    </li>
                                ),
                            )}
                        </ul>
                    </div>
                </div>
            )}

            {editing !== null && (
                <PosPromotionForm
                    row={editing === 'new' ? null : editing}
                    kinds={kinds}
                    outlets={outlets}
                    categories={categories}
                    items={items}
                    currencyCode={currency?.code ?? 'MYR'}
                    onClose={() => setEditing(null)}
                />
            )}
        </PosSettingsShell>
    );
}

PosPromotionsPage.layout = {
    breadcrumbs: posSettingsBreadcrumbs('promotions'),
};
