import { useForm } from '@inertiajs/react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
    FieldLegend,
    FieldSeparator,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import {
    store as storePromotion,
    update as updatePromotion,
} from '@/routes/settings/pos/promotions';
import { unlessRefused } from './pos-unless-refused';

export type PromotionRow = {
    id: number;
    outletId: number | null;
    outletName: string;
    name: string;
    kind: 'happy_hour' | 'bogo' | 'spend_threshold' | 'promo_code';
    kindLabel: string;
    kindTone: 'neutral' | 'warning' | 'success' | 'danger';
    code: string | null;
    discountType: 'percent' | 'fixed';
    discountValue: string;
    minSpend: string | null;
    buyQuantity: number | null;
    getQuantity: number | null;
    targetType: 'all' | 'category' | 'item';
    targetIds: number[];
    daysOfWeek: number[];
    startTime: string | null;
    endTime: string | null;
    startsAt: string | null;
    endsAt: string | null;
    usageLimit: number | null;
    usageCount: number;
    priority: number;
    active: boolean;
};

const DAYS: { value: number; label: string }[] = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];

const DISCOUNT_TYPES: EnumOption[] = [
    { value: 'percent', label: 'Percentage (%)' },
    { value: 'fixed', label: 'Fixed amount' },
];

const TARGET_TYPES: EnumOption[] = [
    { value: 'all', label: 'All menu items' },
    { value: 'category', label: 'Selected categories' },
    { value: 'item', label: 'Selected items' },
];

export function PosPromotionForm({
    row,
    kinds,
    outlets,
    categories,
    items,
    currencyCode,
    onClose,
}: {
    row: PromotionRow | null;
    kinds: EnumOption[];
    outlets: EnumOption[];
    categories: EnumOption[];
    items: EnumOption[];
    currencyCode: string;
    onClose: () => void;
}) {
    const form = useForm({
        name: row?.name ?? '',
        kind: row?.kind ?? 'happy_hour',
        pos_outlet_id: row?.outletId ? String(row.outletId) : '',
        code: row?.code ?? '',
        discount_type: row?.discountType ?? 'percent',
        discount_value: row?.discountValue ?? '10',
        min_spend: row?.minSpend ?? '',
        buy_quantity: row?.buyQuantity ? String(row.buyQuantity) : '1',
        get_quantity: row?.getQuantity ? String(row.getQuantity) : '1',
        target_type: row?.targetType ?? 'all',
        target_ids: row?.targetIds ?? ([] as number[]),
        days_of_week: row?.daysOfWeek ?? ([] as number[]),
        start_time: row?.startTime ?? '',
        end_time: row?.endTime ?? '',
        starts_at: row?.startsAt ?? '',
        ends_at: row?.endsAt ?? '',
        usage_limit: row?.usageLimit ? String(row.usageLimit) : '',
        priority: String(row?.priority ?? 10),
        active: row?.active ?? true,
    });

    const targetList =
        form.data.target_type === 'category'
            ? categories
            : form.data.target_type === 'item'
              ? items
              : [];

    function toggleNumber(list: number[], id: number): number[] {
        return list.includes(id)
            ? list.filter((entry) => entry !== id)
            : [...list, id];
    }

    return (
        <FormOverlay
            variant="sheet"
            size="lg"
            open
            onOpenChange={(open) => !open && onClose()}
            title={row ? `Edit ${row.name}` : 'New promotion'}
            description="Automated discounts apply during order calculation before service charge and tax."
            dirty={form.isDirty}
            errors={form.errors}
            processing={form.processing}
            submitLabel={row ? 'Save promotion' : 'Create promotion'}
            onSubmit={() => {
                form.transform((data) => ({
                    ...data,
                    pos_outlet_id: data.pos_outlet_id || null,
                    code:
                        data.kind === 'promo_code'
                            ? data.code.trim().toUpperCase()
                            : null,
                    min_spend: data.min_spend || null,
                    buy_quantity:
                        data.kind === 'bogo' ? Number(data.buy_quantity) : null,
                    get_quantity:
                        data.kind === 'bogo' ? Number(data.get_quantity) : null,
                    start_time: data.start_time || null,
                    end_time: data.end_time || null,
                    starts_at: data.starts_at || null,
                    ends_at: data.ends_at || null,
                    usage_limit: data.usage_limit || null,
                }));

                const options = {
                    preserveScroll: true,
                    onSuccess: unlessRefused(onClose),
                };

                if (row) {
                    form.put(
                        updatePromotion.url({ promotion: row.id }),
                        options,
                    );
                } else {
                    form.post(storePromotion.url(), options);
                }
            }}
        >
            <FieldGroup>
                <FieldSet>
                    <FieldLegend>Promotion details</FieldLegend>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field data-invalid={!!form.errors.name}>
                            <FieldLabel htmlFor="promo-name">Name</FieldLabel>
                            <Input
                                id="promo-name"
                                maxLength={120}
                                placeholder="e.g. Afternoon Happy Hour"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                autoFocus
                            />
                            <FieldError>{form.errors.name}</FieldError>
                        </Field>
                        <Field data-invalid={!!form.errors.kind}>
                            <FieldLabel htmlFor="promo-kind">
                                Promotion type
                            </FieldLabel>
                            <EnumSelect
                                id="promo-kind"
                                name="kind"
                                options={kinds}
                                value={form.data.kind}
                                onValueChange={(value) =>
                                    form.setData(
                                        'kind',
                                        value as PromotionRow['kind'],
                                    )
                                }
                            />
                            <FieldError>{form.errors.kind}</FieldError>
                        </Field>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field data-invalid={!!form.errors.pos_outlet_id}>
                            <FieldLabel htmlFor="promo-outlet">
                                Outlet
                            </FieldLabel>
                            <EnumSelect
                                id="promo-outlet"
                                name="pos_outlet_id"
                                options={[
                                    { value: '', label: 'All outlets' },
                                    ...outlets,
                                ]}
                                value={form.data.pos_outlet_id}
                                onValueChange={(value) =>
                                    form.setData('pos_outlet_id', value)
                                }
                            />
                            <FieldError>{form.errors.pos_outlet_id}</FieldError>
                        </Field>
                        {form.data.kind === 'promo_code' && (
                            <Field data-invalid={!!form.errors.code}>
                                <FieldLabel htmlFor="promo-code">
                                    Coupon code
                                </FieldLabel>
                                <Input
                                    id="promo-code"
                                    maxLength={40}
                                    placeholder="e.g. WELCOME15"
                                    className="uppercase"
                                    value={form.data.code}
                                    onChange={(event) =>
                                        form.setData('code', event.target.value)
                                    }
                                />
                                <FieldError>{form.errors.code}</FieldError>
                            </Field>
                        )}
                    </div>
                </FieldSet>
                <FieldSeparator />
                <FieldSet>
                    <FieldLegend>Discount and eligibility</FieldLegend>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {form.data.kind !== 'bogo' && (
                            <Field data-invalid={!!form.errors.discount_type}>
                                <FieldLabel htmlFor="promo-dtype">
                                    Discount mode
                                </FieldLabel>
                                <EnumSelect
                                    id="promo-dtype"
                                    name="discount_type"
                                    options={DISCOUNT_TYPES}
                                    value={form.data.discount_type}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'discount_type',
                                            value as 'percent' | 'fixed',
                                        )
                                    }
                                />
                            </Field>
                        )}
                        <Field data-invalid={!!form.errors.discount_value}>
                            <FieldLabel htmlFor="promo-val">
                                {form.data.kind === 'bogo' ||
                                form.data.discount_type === 'percent'
                                    ? 'Discount (%)'
                                    : `Discount (${currencyCode})`}
                            </FieldLabel>
                            <Input
                                id="promo-val"
                                inputMode="decimal"
                                className="tabular-nums"
                                value={form.data.discount_value}
                                onChange={(event) =>
                                    form.setData(
                                        'discount_value',
                                        event.target.value,
                                    )
                                }
                            />
                            <FieldError>
                                {form.errors.discount_value}
                            </FieldError>
                        </Field>
                        {(form.data.kind === 'spend_threshold' ||
                            form.data.kind === 'promo_code') && (
                            <Field data-invalid={!!form.errors.min_spend}>
                                <FieldLabel htmlFor="promo-min">
                                    Min spend ({currencyCode})
                                </FieldLabel>
                                <Input
                                    id="promo-min"
                                    inputMode="decimal"
                                    className="tabular-nums"
                                    placeholder="Optional"
                                    value={form.data.min_spend}
                                    onChange={(event) =>
                                        form.setData(
                                            'min_spend',
                                            event.target.value,
                                        )
                                    }
                                />
                                <FieldError>{form.errors.min_spend}</FieldError>
                            </Field>
                        )}
                    </div>

                    {form.data.kind === 'bogo' && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="promo-buy">
                                    Buy quantity
                                </FieldLabel>
                                <Input
                                    id="promo-buy"
                                    type="number"
                                    min={1}
                                    max={20}
                                    className="tabular-nums"
                                    value={form.data.buy_quantity}
                                    onChange={(event) =>
                                        form.setData(
                                            'buy_quantity',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="promo-get">
                                    Get discounted quantity
                                </FieldLabel>
                                <Input
                                    id="promo-get"
                                    type="number"
                                    min={1}
                                    max={20}
                                    className="tabular-nums"
                                    value={form.data.get_quantity}
                                    onChange={(event) =>
                                        form.setData(
                                            'get_quantity',
                                            event.target.value,
                                        )
                                    }
                                />
                                <FieldDescription>
                                    Use 100% discount for Buy 1 Free 1, or 50%
                                    for half-price second item.
                                </FieldDescription>
                            </Field>
                        </div>
                    )}

                    <Field>
                        <FieldLabel htmlFor="promo-target">
                            Applies to
                        </FieldLabel>
                        <EnumSelect
                            id="promo-target"
                            name="target_type"
                            options={TARGET_TYPES}
                            value={form.data.target_type}
                            onValueChange={(value) => {
                                form.setData(
                                    'target_type',
                                    value as 'all' | 'category' | 'item',
                                );
                                form.setData('target_ids', []);
                            }}
                        />
                    </Field>

                    {targetList.length > 0 && (
                        <div className="flex max-h-40 flex-col gap-2 overflow-y-auto rounded-lg border bg-muted/20 p-3">
                            {targetList.map((entry) => {
                                const id = Number(entry.value);
                                const checked =
                                    form.data.target_ids.includes(id);

                                return (
                                    <label
                                        key={entry.value}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={checked}
                                            onCheckedChange={() =>
                                                form.setData(
                                                    'target_ids',
                                                    toggleNumber(
                                                        form.data.target_ids,
                                                        id,
                                                    ),
                                                )
                                            }
                                        />
                                        <span>{entry.label}</span>
                                    </label>
                                );
                            })}
                        </div>
                    )}
                </FieldSet>
                <FieldSeparator />
                <FieldSet>
                    <FieldLegend>Schedule and limits</FieldLegend>
                    <FieldSet className="gap-2">
                        <FieldLegend variant="label">Active days</FieldLegend>
                        <FieldDescription>
                            Leave blank to apply every day.
                        </FieldDescription>
                        <div className="flex flex-wrap gap-1.5">
                            {DAYS.map((day) => {
                                const picked = form.data.days_of_week.includes(
                                    day.value,
                                );

                                return (
                                    <Button
                                        key={day.value}
                                        type="button"
                                        size="sm"
                                        aria-pressed={picked}
                                        className="max-sm:min-h-11"
                                        variant={picked ? 'default' : 'outline'}
                                        onClick={() =>
                                            form.setData(
                                                'days_of_week',
                                                toggleNumber(
                                                    form.data.days_of_week,
                                                    day.value,
                                                ),
                                            )
                                        }
                                    >
                                        {day.label}
                                    </Button>
                                );
                            })}
                        </div>
                    </FieldSet>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="promo-start-time">
                                Start time (optional)
                            </FieldLabel>
                            <Input
                                id="promo-start-time"
                                type="time"
                                value={form.data.start_time}
                                onChange={(event) =>
                                    form.setData(
                                        'start_time',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="promo-end-time">
                                End time (optional)
                            </FieldLabel>
                            <Input
                                id="promo-end-time"
                                type="time"
                                value={form.data.end_time}
                                onChange={(event) =>
                                    form.setData('end_time', event.target.value)
                                }
                            />
                        </Field>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field>
                            <FieldLabel htmlFor="promo-starts-at">
                                Valid from
                            </FieldLabel>
                            <Input
                                id="promo-starts-at"
                                type="date"
                                value={form.data.starts_at}
                                onChange={(event) =>
                                    form.setData(
                                        'starts_at',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="promo-ends-at">
                                Valid until
                            </FieldLabel>
                            <Input
                                id="promo-ends-at"
                                type="date"
                                value={form.data.ends_at}
                                onChange={(event) =>
                                    form.setData('ends_at', event.target.value)
                                }
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="promo-limit">
                                Usage cap (optional)
                            </FieldLabel>
                            <Input
                                id="promo-limit"
                                type="number"
                                min={1}
                                className="tabular-nums"
                                placeholder="Unlimited"
                                value={form.data.usage_limit}
                                onChange={(event) =>
                                    form.setData(
                                        'usage_limit',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                </FieldSet>
                <FieldSeparator />
                <Field orientation="horizontal">
                    <div className="flex flex-col gap-0.5">
                        <FieldLabel htmlFor="promo-active">
                            Promotion active
                        </FieldLabel>
                        <FieldDescription>
                            Inactive rules are skipped during checkout
                            calculation.
                        </FieldDescription>
                    </div>
                    <Switch
                        id="promo-active"
                        checked={form.data.active}
                        onCheckedChange={(checked) =>
                            form.setData('active', checked)
                        }
                    />
                </Field>
            </FieldGroup>
        </FormOverlay>
    );
}
