import { router, useForm } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    PackageCheck,
    Plus,
    Trash2,
    Truck,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import {
    cancel as cancelPurchaseOrder,
    receive as receivePurchaseOrder,
    store as storePurchaseOrder,
} from '@/routes/settings/pos/purchase-orders';
import {
    store as storeSupplier,
    update as updateSupplier,
} from '@/routes/settings/pos/suppliers';
import type { IngredientRow } from './pos-inventory-panels';
import { formatQty } from './pos-inventory-panels';
import { unlessRefused } from './pos-unless-refused';

export type SupplierRow = {
    id: number;
    name: string;
    contactName: string | null;
    email: string | null;
    phone: string | null;
    notes: string | null;
    active: boolean;
};

export type PurchaseOrderLineRow = {
    id: number;
    ingredientId: number;
    ingredientName: string;
    purchaseUnit: string;
    quantityOrdered: string;
    unitCost: string;
    quantityReceived: string;
};

export type PurchaseOrderRow = {
    id: number;
    poNumber: string;
    supplierId: number;
    supplierName: string;
    status: 'draft' | 'ordered' | 'received' | 'cancelled';
    statusLabel: string;
    statusTone: 'neutral' | 'warning' | 'success' | 'danger';
    expectedDate: string | null;
    note: string | null;
    createdAt: string | null;
    receivedAt: string | null;
    lines: PurchaseOrderLineRow[];
};

function SupplierDialog({
    supplier,
    onClose,
}: {
    supplier: SupplierRow | null;
    onClose: () => void;
}) {
    const form = useForm({
        name: supplier?.name ?? '',
        contact_name: supplier?.contactName ?? '',
        email: supplier?.email ?? '',
        phone: supplier?.phone ?? '',
        notes: supplier?.notes ?? '',
        active: supplier?.active ?? true,
    });

    return (
        <FormOverlay
            variant="sheet"
            open
            onOpenChange={(value) => !value && onClose()}
            title={supplier ? `Edit ${supplier.name}` : 'Add supplier'}
            description="Keep vendor contacts ready for back-of-house purchase orders and deliveries."
            errors={form.errors}
            processing={form.processing}
            submitLabel={supplier ? 'Save supplier' : 'Create supplier'}
            onSubmit={() => {
                const options = {
                    preserveScroll: true,
                    onSuccess: unlessRefused(onClose),
                };

                if (supplier) {
                    form.put(
                        updateSupplier.url({ supplier: supplier.id }),
                        options,
                    );
                } else {
                    form.post(storeSupplier.url(), options);
                }
            }}
        >
            <div className="flex flex-col gap-4">
                <Field data-invalid={!!form.errors.name}>
                    <FieldLabel htmlFor="sup-name">Supplier name</FieldLabel>
                    <Input
                        id="sup-name"
                        maxLength={120}
                        placeholder="e.g. Fresh Dairy Sdn Bhd"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        autoFocus
                    />
                    <FieldError>{form.errors.name}</FieldError>
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field data-invalid={!!form.errors.contact_name}>
                        <FieldLabel htmlFor="sup-contact">
                            Contact person
                        </FieldLabel>
                        <Input
                            id="sup-contact"
                            maxLength={120}
                            value={form.data.contact_name}
                            onChange={(event) =>
                                form.setData('contact_name', event.target.value)
                            }
                        />
                        <FieldError>{form.errors.contact_name}</FieldError>
                    </Field>
                    <Field data-invalid={!!form.errors.phone}>
                        <FieldLabel htmlFor="sup-phone">Phone</FieldLabel>
                        <Input
                            id="sup-phone"
                            type="tel"
                            maxLength={40}
                            placeholder="+60123456789"
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                        />
                        <FieldError>{form.errors.phone}</FieldError>
                    </Field>
                </div>
                <Field data-invalid={!!form.errors.email}>
                    <FieldLabel htmlFor="sup-email">Email</FieldLabel>
                    <Input
                        id="sup-email"
                        type="email"
                        maxLength={255}
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                    />
                    <FieldError>{form.errors.email}</FieldError>
                </Field>
                <Field data-invalid={!!form.errors.notes}>
                    <FieldLabel htmlFor="sup-notes">Notes</FieldLabel>
                    <Textarea
                        id="sup-notes"
                        rows={3}
                        placeholder="Delivery days, minimum order, payment terms"
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                    <FieldError>{form.errors.notes}</FieldError>
                </Field>
                <div className="flex items-center justify-between gap-4 rounded-xl border bg-card p-4">
                    <div className="flex flex-col gap-0.5">
                        <FieldLabel htmlFor="sup-active">
                            Supplier active
                        </FieldLabel>
                        <FieldDescription>
                            Inactive suppliers stay on past purchase orders.
                        </FieldDescription>
                    </div>
                    <Switch
                        id="sup-active"
                        checked={form.data.active}
                        onCheckedChange={(checked) =>
                            form.setData('active', checked)
                        }
                    />
                </div>
            </div>
        </FormOverlay>
    );
}

function CreatePurchaseOrderDialog({
    outletId,
    outletName,
    suppliers,
    ingredients,
    currencyCode,
    onClose,
}: {
    outletId: number;
    outletName: string;
    suppliers: SupplierRow[];
    ingredients: IngredientRow[];
    currencyCode: string;
    onClose: () => void;
}) {
    const activeSuppliers: EnumOption[] = suppliers
        .filter((s) => s.active)
        .map((s) => ({ value: String(s.id), label: s.name }));
    const ingredientOptions: EnumOption[] = ingredients
        .filter((i) => i.active)
        .map((i) => ({
            value: String(i.id),
            label: `${i.name} (${i.purchaseUnit ?? i.baseUnit})`,
        }));

    const form = useForm<{
        pos_supplier_id: string;
        expected_date: string;
        note: string;
        lines: {
            ingredient_id: string;
            quantity_ordered: string;
            unit_cost: string;
        }[];
    }>({
        pos_supplier_id: activeSuppliers[0]?.value ?? '',
        expected_date: '',
        note: '',
        lines: [
            {
                ingredient_id: ingredientOptions[0]?.value ?? '',
                quantity_ordered: '1',
                unit_cost: '0',
            },
        ],
    });

    function patchLine(
        index: number,
        change: Partial<{
            ingredient_id: string;
            quantity_ordered: string;
            unit_cost: string;
        }>,
    ) {
        form.setData(
            'lines',
            form.data.lines.map((row, at) =>
                at === index ? { ...row, ...change } : row,
            ),
        );
    }

    return (
        <FormOverlay
            variant="sheet"
            size="lg"
            open
            onOpenChange={(value) => !value && onClose()}
            title={`New purchase order · ${outletName}`}
            description="Raise an order to a supplier in purchase units. Receive it later to update on-hand stock and moving-average cost."
            errors={form.errors}
            processing={form.processing}
            submitLabel="Create purchase order"
            submitDisabled={
                activeSuppliers.length === 0 || form.data.lines.length === 0
            }
            onSubmit={() => {
                form.post(storePurchaseOrder.url({ outlet: outletId }), {
                    preserveScroll: true,
                    onSuccess: unlessRefused(onClose),
                });
            }}
        >
            <div className="flex flex-col gap-4">
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field data-invalid={!!form.errors.pos_supplier_id}>
                        <FieldLabel htmlFor="po-supplier">Supplier</FieldLabel>
                        <SearchableSelect
                            id="po-supplier"
                            name="pos_supplier_id"
                            options={activeSuppliers}
                            value={form.data.pos_supplier_id}
                            placeholder="Pick supplier"
                            onValueChange={(value) =>
                                form.setData('pos_supplier_id', value)
                            }
                            clearable={false}
                        />
                        <FieldError>{form.errors.pos_supplier_id}</FieldError>
                    </Field>
                    <Field data-invalid={!!form.errors.expected_date}>
                        <FieldLabel htmlFor="po-date">
                            Expected delivery (optional)
                        </FieldLabel>
                        <Input
                            id="po-date"
                            type="date"
                            value={form.data.expected_date}
                            onChange={(event) =>
                                form.setData(
                                    'expected_date',
                                    event.target.value,
                                )
                            }
                        />
                        <FieldError>{form.errors.expected_date}</FieldError>
                    </Field>
                </div>

                <div className="flex flex-col gap-2">
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-sm font-medium text-foreground">
                            Order lines (in purchase units)
                        </span>
                        <Button
                            type="button"
                            size="xs"
                            variant="outline"
                            onClick={() =>
                                form.setData('lines', [
                                    ...form.data.lines,
                                    {
                                        ingredient_id: '',
                                        quantity_ordered: '1',
                                        unit_cost: '0',
                                    },
                                ])
                            }
                        >
                            <Plus data-icon="inline-start" aria-hidden="true" />
                            Add line
                        </Button>
                    </div>
                    {form.data.lines.map((line, index) => (
                        <div
                            key={index}
                            className="grid gap-2 rounded-lg border bg-muted/20 p-3 sm:grid-cols-[minmax(0,1fr)_6.5rem_7.5rem_auto]"
                        >
                            <Field>
                                <FieldLabel htmlFor={`po-ing-${index}`}>
                                    Ingredient
                                </FieldLabel>
                                <SearchableSelect
                                    id={`po-ing-${index}`}
                                    name={`lines[${index}][ingredient_id]`}
                                    options={ingredientOptions}
                                    value={line.ingredient_id}
                                    placeholder="Pick ingredient"
                                    onValueChange={(value) =>
                                        patchLine(index, {
                                            ingredient_id: value,
                                        })
                                    }
                                    clearable={false}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor={`po-qty-${index}`}>
                                    Qty
                                </FieldLabel>
                                <Input
                                    id={`po-qty-${index}`}
                                    inputMode="decimal"
                                    className="tabular-nums"
                                    value={line.quantity_ordered}
                                    onChange={(event) =>
                                        patchLine(index, {
                                            quantity_ordered:
                                                event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor={`po-cost-${index}`}>
                                    Cost ({currencyCode})
                                </FieldLabel>
                                <Input
                                    id={`po-cost-${index}`}
                                    inputMode="decimal"
                                    className="tabular-nums"
                                    value={line.unit_cost}
                                    onChange={(event) =>
                                        patchLine(index, {
                                            unit_cost: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <div className="flex items-end">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Remove line"
                                    disabled={form.data.lines.length <= 1}
                                    onClick={() =>
                                        form.setData(
                                            'lines',
                                            form.data.lines.filter(
                                                (_, at) => at !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>

                <Field data-invalid={!!form.errors.note}>
                    <FieldLabel htmlFor="po-note">Note (optional)</FieldLabel>
                    <Input
                        id="po-note"
                        maxLength={500}
                        placeholder="Delivery instructions or supplier reference"
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                    />
                    <FieldError>{form.errors.note}</FieldError>
                </Field>
            </div>
        </FormOverlay>
    );
}

function ReceivePurchaseOrderDialog({
    order,
    currencyCode,
    onClose,
}: {
    order: PurchaseOrderRow;
    currencyCode: string;
    onClose: () => void;
}) {
    const form = useForm({
        lines: order.lines.map((line) => ({
            line_id: line.id,
            ingredientName: line.ingredientName,
            purchaseUnit: line.purchaseUnit,
            quantity_received: String(Number(line.quantityOrdered)),
            unit_cost: String(Number(line.unitCost)),
        })),
    });

    function patchLine(
        index: number,
        change: Partial<{ quantity_received: string; unit_cost: string }>,
    ) {
        form.setData(
            'lines',
            form.data.lines.map((row, at) =>
                at === index ? { ...row, ...change } : row,
            ),
        );
    }

    return (
        <FormOverlay
            variant="dialog"
            open
            onOpenChange={(value) => !value && onClose()}
            title={`Receive ${order.poNumber}`}
            description={`Confirm delivered quantities and unit costs from ${order.supplierName}. Stock and moving-average cost update immediately.`}
            errors={form.errors}
            processing={form.processing}
            submitLabel="Post goods received"
            onSubmit={() => {
                form.transform((data) => ({
                    lines: data.lines.map((line) => ({
                        line_id: line.line_id,
                        quantity_received: line.quantity_received,
                        unit_cost: line.unit_cost,
                    })),
                }));
                form.post(
                    receivePurchaseOrder.url({ purchaseOrder: order.id }),
                    {
                        preserveScroll: true,
                        onSuccess: unlessRefused(onClose),
                    },
                );
            }}
        >
            <div className="flex flex-col gap-3">
                {form.data.lines.map((line, index) => (
                    <div
                        key={line.line_id}
                        className="grid gap-2 rounded-lg border bg-muted/20 p-3 sm:grid-cols-[minmax(0,1fr)_6.5rem_7.5rem]"
                    >
                        <div className="flex flex-col justify-center">
                            <span className="font-medium text-foreground">
                                {line.ingredientName}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                Per {line.purchaseUnit}
                            </span>
                        </div>
                        <Field>
                            <FieldLabel htmlFor={`grn-qty-${line.line_id}`}>
                                Received
                            </FieldLabel>
                            <Input
                                id={`grn-qty-${line.line_id}`}
                                inputMode="decimal"
                                className="tabular-nums"
                                value={line.quantity_received}
                                onChange={(event) =>
                                    patchLine(index, {
                                        quantity_received: event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor={`grn-cost-${line.line_id}`}>
                                Cost ({currencyCode})
                            </FieldLabel>
                            <Input
                                id={`grn-cost-${line.line_id}`}
                                inputMode="decimal"
                                className="tabular-nums"
                                value={line.unit_cost}
                                onChange={(event) =>
                                    patchLine(index, {
                                        unit_cost: event.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                ))}
            </div>
        </FormOverlay>
    );
}

export function PosProcurementPanel({
    outletId,
    outletName,
    suppliers,
    purchaseOrders,
    ingredients,
    currencyCode,
}: {
    outletId: number | null;
    outletName: string | null;
    suppliers: SupplierRow[];
    purchaseOrders: PurchaseOrderRow[];
    ingredients: IngredientRow[];
    currencyCode: string;
}) {
    const [editingSupplier, setEditingSupplier] = useState<
        SupplierRow | 'new' | null
    >(null);
    const [creatingPo, setCreatingPo] = useState(false);
    const [receivingPo, setReceivingPo] = useState<PurchaseOrderRow | null>(
        null,
    );
    const [cancellingId, setCancellingId] = useState<number | null>(null);

    return (
        <div className="flex flex-col gap-5">
            <section className="overflow-hidden rounded-xl border bg-card">
                <header className="flex flex-wrap items-center justify-between gap-3 border-b bg-muted/35 px-4 py-3.5">
                    <div className="flex items-center gap-2">
                        <Building2
                            aria-hidden="true"
                            className="size-4 text-muted-foreground"
                        />
                        <h3 className="font-heading text-sm font-semibold text-foreground">
                            Suppliers
                        </h3>
                        <Badge variant="outline" className="tabular-nums">
                            {suppliers.length}
                        </Badge>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setEditingSupplier('new')}
                    >
                        <Plus data-icon="inline-start" aria-hidden="true" />
                        Add supplier
                    </Button>
                </header>

                {suppliers.length === 0 ? (
                    <div className="p-8">
                        <EmptyState
                            icon={Building2}
                            title="No suppliers yet"
                            description="Add your ingredient vendors to create purchase orders and track deliveries."
                            action={
                                <Button
                                    type="button"
                                    onClick={() => setEditingSupplier('new')}
                                >
                                    <Plus
                                        data-icon="inline-start"
                                        aria-hidden="true"
                                    />
                                    Add first supplier
                                </Button>
                            }
                        />
                    </div>
                ) : (
                    <div className="divide-y">
                        {suppliers.map((supplier) => (
                            <div
                                key={supplier.id}
                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                            >
                                <div className="flex min-w-0 flex-col gap-0.5">
                                    <div className="flex items-center gap-2">
                                        <span className="font-medium text-foreground">
                                            {supplier.name}
                                        </span>
                                        {!supplier.active && (
                                            <Badge variant="secondary">
                                                Inactive
                                            </Badge>
                                        )}
                                    </div>
                                    <span className="text-xs text-muted-foreground">
                                        {[
                                            supplier.contactName,
                                            supplier.phone,
                                            supplier.email,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ') ||
                                            'No contact details'}
                                    </span>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditingSupplier(supplier)}
                                >
                                    Edit
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </section>

            {outletId !== null && outletName !== null && (
                <section className="overflow-hidden rounded-xl border bg-card">
                    <header className="flex flex-wrap items-center justify-between gap-3 border-b bg-muted/35 px-4 py-3.5">
                        <div className="flex items-center gap-2">
                            <Truck
                                aria-hidden="true"
                                className="size-4 text-muted-foreground"
                            />
                            <h3 className="font-heading text-sm font-semibold text-foreground">
                                Purchase orders · {outletName}
                            </h3>
                            <Badge variant="outline" className="tabular-nums">
                                {purchaseOrders.length}
                            </Badge>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            disabled={
                                suppliers.filter((s) => s.active).length ===
                                    0 || ingredients.length === 0
                            }
                            focusableWhenDisabled
                            onClick={() => setCreatingPo(true)}
                        >
                            <Plus data-icon="inline-start" aria-hidden="true" />
                            New purchase order
                        </Button>
                    </header>

                    {purchaseOrders.length === 0 ? (
                        <div className="p-8">
                            <EmptyState
                                icon={Truck}
                                title="No purchase orders for this outlet"
                                description="Raise a purchase order and receive delivered goods directly into stock."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {purchaseOrders.map((po) => {
                                const open =
                                    po.status === 'draft' ||
                                    po.status === 'ordered';
                                const total = po.lines.reduce(
                                    (sum, line) =>
                                        sum +
                                        Number(line.quantityOrdered) *
                                            Number(line.unitCost),
                                    0,
                                );

                                return (
                                    <div
                                        key={po.id}
                                        className="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="flex min-w-0 flex-col gap-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-heading text-sm font-semibold text-foreground tabular-nums">
                                                    {po.poNumber}
                                                </span>
                                                <StatusBadge
                                                    status={{
                                                        value: po.status,
                                                        label: po.statusLabel,
                                                        tone: po.statusTone,
                                                    }}
                                                />
                                                <span className="text-sm text-foreground">
                                                    {po.supplierName}
                                                </span>
                                            </div>
                                            <p className="text-xs text-muted-foreground tabular-nums">
                                                {po.lines.length}{' '}
                                                {po.lines.length === 1
                                                    ? 'line'
                                                    : 'lines'}{' '}
                                                · Est. {currencyCode}{' '}
                                                {formatQty(total)}
                                                {po.expectedDate
                                                    ? ` · Expected ${po.expectedDate}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {open && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        onClick={() =>
                                                            setReceivingPo(po)
                                                        }
                                                    >
                                                        <PackageCheck
                                                            data-icon="inline-start"
                                                            aria-hidden="true"
                                                        />
                                                        Receive goods
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        disabled={
                                                            cancellingId ===
                                                            po.id
                                                        }
                                                        focusableWhenDisabled
                                                        onClick={() =>
                                                            router.post(
                                                                cancelPurchaseOrder.url(
                                                                    {
                                                                        purchaseOrder:
                                                                            po.id,
                                                                    },
                                                                ),
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                    onStart:
                                                                        () =>
                                                                            setCancellingId(
                                                                                po.id,
                                                                            ),
                                                                    onFinish:
                                                                        () =>
                                                                            setCancellingId(
                                                                                null,
                                                                            ),
                                                                },
                                                            )
                                                        }
                                                    >
                                                        {cancellingId ===
                                                        po.id ? (
                                                            <Spinner data-icon="inline-start" />
                                                        ) : (
                                                            <XCircle
                                                                data-icon="inline-start"
                                                                aria-hidden="true"
                                                            />
                                                        )}
                                                        Cancel
                                                    </Button>
                                                </>
                                            )}
                                            {po.status === 'received' && (
                                                <span className="inline-flex items-center gap-1 text-xs font-medium text-success">
                                                    <CheckCircle2
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    Received into stock
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>
            )}

            {editingSupplier !== null && (
                <SupplierDialog
                    supplier={
                        editingSupplier === 'new' ? null : editingSupplier
                    }
                    onClose={() => setEditingSupplier(null)}
                />
            )}

            {creatingPo && outletId !== null && outletName !== null && (
                <CreatePurchaseOrderDialog
                    outletId={outletId}
                    outletName={outletName}
                    suppliers={suppliers}
                    ingredients={ingredients}
                    currencyCode={currencyCode}
                    onClose={() => setCreatingPo(false)}
                />
            )}

            {receivingPo !== null && (
                <ReceivePurchaseOrderDialog
                    order={receivingPo}
                    currencyCode={currencyCode}
                    onClose={() => setReceivingPo(null)}
                />
            )}
        </div>
    );
}
