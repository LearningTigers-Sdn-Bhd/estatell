import { Plus, ShoppingBag, Utensils } from 'lucide-react';
import { useState } from 'react';
import { MoneyText } from '@/components/pms/money-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Empty,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
} from '@/components/ui/empty';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';

export type QrLocale = 'en' | 'ms' | 'zh';

export type QrTranslations = {
    ms?: { name?: string | null; description?: string | null };
    zh?: { name?: string | null; description?: string | null };
} | null;

export function localizedName(
    fallback: string,
    translations: QrTranslations | undefined,
    locale: QrLocale,
): string {
    if (locale === 'en' || !translations) {
        return fallback;
    }

    const translated = translations[locale]?.name?.trim();

    return translated && translated !== '' ? translated : fallback;
}

export function localizedDescription(
    fallback: string | null | undefined,
    translations: QrTranslations | undefined,
    locale: QrLocale,
): string | null {
    if (locale !== 'en' && translations) {
        const translated = translations[locale]?.description?.trim();

        if (translated && translated !== '') {
            return translated;
        }
    }

    return fallback ?? null;
}

export function QrLanguageSwitcher({
    locale,
    onChange,
}: {
    locale: QrLocale;
    onChange: (next: QrLocale) => void;
}) {
    const options: { value: QrLocale; label: string }[] = [
        { value: 'en', label: 'EN' },
        { value: 'ms', label: 'BM' },
        { value: 'zh', label: '中文' },
    ];

    return (
        <div
            role="group"
            aria-label="Menu language"
            className="inline-flex shrink-0 items-center rounded-lg border bg-muted/40 p-0.5"
        >
            {options.map((opt) => (
                <button
                    key={opt.value}
                    type="button"
                    aria-pressed={locale === opt.value}
                    onClick={() => onChange(opt.value)}
                    className={`min-h-8 rounded-md px-2.5 text-xs font-medium transition-colors ${
                        locale === opt.value
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    }`}
                >
                    {opt.label}
                </button>
            ))}
        </div>
    );
}

export type QrVariant = {
    id: number;
    name: string;
    price: string;
    soldOut: boolean;
};

export type QrModifierOption = {
    id: number;
    name: string;
    translations?: QrTranslations;
    priceDelta: string;
};

export type QrModifierGroup = {
    id: number;
    name: string;
    translations?: QrTranslations;
    minSelect: number;
    maxSelect: number | null;
    maxPerOption: number;
    freeIncludedCount: number;
    options: QrModifierOption[];
};

export type QrComboSlotOption = {
    variantId: number;
    name: string;
    upcharge: string;
};

export type QrComboSlot = {
    id: number;
    name: string;
    min: number;
    max: number;
    options: QrComboSlotOption[];
};

export type QrItem = {
    id: number;
    name: string;
    description?: string | null;
    translations?: QrTranslations;
    imageUrl?: string | null;
    isCombo?: boolean;
    variants: QrVariant[];
    modifierGroups?: QrModifierGroup[];
    comboSlots?: QrComboSlot[];
};

export type QrCategory = {
    id: number;
    name: string;
    translations?: QrTranslations;
    items: QrItem[];
};

export type QrLine = {
    variant_id: number;
    quantity: number;
    note: string | null;
    modifier_option_ids?: number[];
    combo_selections?: Record<number, number[]>;
};

type CartRow = {
    key: string;
    variant: QrVariant;
    item: string;
    quantity: number;
    unitTotal: number;
    summary: string[];
    modifierOptionIds: number[];
    comboSelections: Record<number, number[]>;
    note: string;
};

type Customizing = {
    item: QrItem;
    variant: QrVariant;
    modifiers: Record<number, number>;
    combos: Record<number, number[]>;
    note: string;
};

const tableMenuText = {
    en: {
        menu: 'Menu',
        order: 'Your order',
        viewOrder: 'View order',
        placeOrder: 'Place order',
        payFirst: 'Place your order, then pay before it goes to the kitchen.',
        emptyMenu: 'No dishes available',
        emptyCart: 'Add a dish to start your order.',
        add: 'Add',
        soldOut: 'Sold out',
        combo: 'Combo',
    },
    ms: {
        menu: 'Menu',
        order: 'Pesanan anda',
        viewOrder: 'Lihat pesanan',
        placeOrder: 'Buat pesanan',
        payFirst: 'Buat pesanan dan bayar sebelum pesanan dihantar ke dapur.',
        emptyMenu: 'Tiada hidangan tersedia',
        emptyCart: 'Tambah hidangan untuk mula memesan.',
        add: 'Tambah',
        soldOut: 'Habis',
        combo: 'Kombo',
    },
    zh: {
        menu: '菜单',
        order: '您的订单',
        viewOrder: '查看订单',
        placeOrder: '下单',
        payFirst: '下单后请先付款，订单才会送往厨房。',
        emptyMenu: '暂无菜品',
        emptyCart: '添加菜品以开始点餐。',
        add: '添加',
        soldOut: '售罄',
        combo: '套餐',
    },
};

function modifierExtraForGroup(
    group: QrModifierGroup,
    counts: Record<number, number>,
): number {
    const chosen: number[] = [];

    for (const option of group.options) {
        const count = counts[option.id] ?? 0;

        for (let i = 0; i < count; i++) {
            chosen.push(Number(option.priceDelta));
        }
    }

    chosen.sort((a, b) => a - b);

    return chosen.reduce(
        (sum, delta, index) =>
            sum + (index < group.freeIncludedCount || delta < 0 ? 0 : delta),
        0,
    );
}

function customizingUnitPrice(state: Customizing): number {
    let total = Number(state.variant.price);

    for (const group of state.item.modifierGroups ?? []) {
        total += modifierExtraForGroup(group, state.modifiers);
    }

    for (const slot of state.item.comboSlots ?? []) {
        const picked = state.combos[slot.id] ?? [];

        for (const variantId of picked) {
            const option = slot.options.find(
                (entry) => entry.variantId === variantId,
            );

            if (option) {
                total += Number(option.upcharge);
            }
        }
    }

    return total;
}

function customizingValid(state: Customizing): boolean {
    for (const group of state.item.modifierGroups ?? []) {
        const total = group.options.reduce(
            (sum, option) => sum + (state.modifiers[option.id] ?? 0),
            0,
        );

        if (
            total < group.minSelect ||
            (group.maxSelect !== null && total > group.maxSelect)
        ) {
            return false;
        }
    }

    for (const slot of state.item.comboSlots ?? []) {
        const count = (state.combos[slot.id] ?? []).length;

        if (count < slot.min || count > slot.max) {
            return false;
        }
    }

    return true;
}

function defaultCombos(item: QrItem): Record<number, number[]> {
    const combos: Record<number, number[]> = {};

    for (const slot of item.comboSlots ?? []) {
        if (slot.min === 1 && slot.options.length === 1) {
            combos[slot.id] = [slot.options[0].variantId];
        } else {
            combos[slot.id] = [];
        }
    }

    return combos;
}

/**
 * A guest's menu and cart. Prices and sold-out flags come from the server; the cart only adds up what the guest picked, and
 * the server prices the order again when it is sent.
 */
export function QrMenu({
    categories,
    currency,
    allowRemark,
    serviceChargeRate,
    maxQuantity,
    sending,
    locale = 'en',
    tableLayout = false,
    payFirst = false,
    onSend,
}: {
    categories: QrCategory[];
    currency: App.Data.Property.CurrencyData | null;
    allowRemark: boolean;
    serviceChargeRate?: string | null;
    /** The most of one variant a single order may hold. No limit when left out. */
    maxQuantity?: number;
    sending: boolean;
    locale?: QrLocale;
    tableLayout?: boolean;
    payFirst?: boolean;
    onSend: (lines: QrLine[], clearCart: () => void) => void;
}) {
    const [categoryId, setCategoryId] = useState<number | null>(
        categories[0]?.id ?? null,
    );
    const [cart, setCart] = useState<Record<string, CartRow>>({});
    const [remark, setRemark] = useState('');
    const [customizing, setCustomizing] = useState<Customizing | null>(null);
    const [reviewing, setReviewing] = useState(false);

    const category =
        categories.find((row) => row.id === categoryId) ?? categories[0];
    const rows = Object.values(cart);
    const text = tableMenuText[locale];
    const itemCount = rows.reduce((sum, row) => sum + row.quantity, 0);
    const total = rows.reduce(
        (sum, row) => sum + row.unitTotal * row.quantity,
        0,
    );

    // What the cashier will bill: the cart plus the service charge of the order type, so the guest is not surprised.
    const payable = total * (1 + Number(serviceChargeRate ?? 0) / 100);
    const serviceChargeLabel =
        serviceChargeRate != null
            ? locale === 'ms'
                ? `(termasuk ${Number(serviceChargeRate)}% caj perkhidmatan)`
                : locale === 'zh'
                  ? `（含 ${Number(serviceChargeRate)}% 服务费）`
                  : `(incl. ${Number(serviceChargeRate)}% service charge)`
            : null;

    const clearCart = () => {
        setCart({});
        setRemark('');
        setReviewing(false);
    };

    const addConfigured = (
        item: QrItem,
        variant: QrVariant,
        modifierOptionIds: number[],
        comboSelections: Record<number, number[]>,
        summary: string[],
        unitTotal: number,
        lineNote: string,
    ) => {
        const sortedMods = [...modifierOptionIds].sort((a, b) => a - b);
        const comboKey = Object.entries(comboSelections)
            .sort(([a], [b]) => Number(a) - Number(b))
            .map(
                ([slotId, ids]) =>
                    `${slotId}:${[...ids].sort((a, b) => a - b).join(',')}`,
            )
            .join(';');
        const key = `${variant.id}|${sortedMods.join(',')}|${comboKey}|${lineNote.trim()}`;

        setCart((current) => ({
            ...current,
            [key]: {
                key,
                variant,
                item: item.name,
                quantity: Math.min(
                    maxQuantity ?? Infinity,
                    (current[key]?.quantity ?? 0) + 1,
                ),
                unitTotal,
                summary,
                modifierOptionIds: sortedMods,
                comboSelections,
                note: lineNote.trim(),
            },
        }));
    };

    const handleVariantTap = (item: QrItem, variant: QrVariant) => {
        const needsDialog =
            Boolean(item.isCombo) ||
            (item.comboSlots?.length ?? 0) > 0 ||
            (item.modifierGroups?.length ?? 0) > 0;

        if (!needsDialog) {
            addConfigured(item, variant, [], {}, [], Number(variant.price), '');

            return;
        }

        setCustomizing({
            item,
            variant,
            modifiers: {},
            combos: defaultCombos(item),
            note: '',
        });
    };

    const confirmCustomizing = () => {
        if (customizing === null || !customizingValid(customizing)) {
            return;
        }

        const modifierOptionIds: number[] = [];
        const summary: string[] = [];

        for (const slot of customizing.item.comboSlots ?? []) {
            for (const variantId of customizing.combos[slot.id] ?? []) {
                const option = slot.options.find(
                    (entry) => entry.variantId === variantId,
                );

                if (option) {
                    summary.push(option.name);
                }
            }
        }

        for (const group of customizing.item.modifierGroups ?? []) {
            for (const option of group.options) {
                const count = customizing.modifiers[option.id] ?? 0;

                for (let i = 0; i < count; i++) {
                    modifierOptionIds.push(option.id);
                }

                if (count > 0) {
                    summary.push(
                        count > 1 ? `${count}× ${option.name}` : option.name,
                    );
                }
            }
        }

        addConfigured(
            customizing.item,
            customizing.variant,
            modifierOptionIds,
            customizing.combos,
            summary,
            customizingUnitPrice(customizing),
            allowRemark ? customizing.note : '',
        );
        setCustomizing(null);
    };

    const change = (key: string, quantity: number) =>
        setCart((current) => {
            const next = { ...current };

            if (quantity <= 0) {
                delete next[key];
            } else if (next[key]) {
                next[key] = { ...next[key], quantity };
            }

            return next;
        });

    const toggleModifier = (
        group: QrModifierGroup,
        optionId: number,
        delta: number,
    ) => {
        setCustomizing((current) => {
            if (current === null) {
                return null;
            }

            const existing = current.modifiers[optionId] ?? 0;
            const groupTotal = group.options.reduce(
                (sum, option) => sum + (current.modifiers[option.id] ?? 0),
                0,
            );

            // Single-select group: tapping another choice switches to it cleanly.
            if (
                group.maxSelect === 1 &&
                group.maxPerOption === 1 &&
                delta > 0
            ) {
                const nextModifiers = { ...current.modifiers };

                for (const option of group.options) {
                    delete nextModifiers[option.id];
                }

                nextModifiers[optionId] = 1;

                return { ...current, modifiers: nextModifiers };
            }

            const nextCount = existing + delta;

            if (nextCount < 0 || nextCount > group.maxPerOption) {
                return current;
            }

            if (
                delta > 0 &&
                group.maxSelect !== null &&
                groupTotal >= group.maxSelect
            ) {
                return current;
            }

            const nextModifiers = { ...current.modifiers };

            if (nextCount === 0) {
                delete nextModifiers[optionId];
            } else {
                nextModifiers[optionId] = nextCount;
            }

            return { ...current, modifiers: nextModifiers };
        });
    };

    const toggleComboOption = (slot: QrComboSlot, variantId: number) => {
        setCustomizing((current) => {
            if (current === null) {
                return null;
            }

            const picked = current.combos[slot.id] ?? [];
            const has = picked.includes(variantId);

            if (has) {
                return {
                    ...current,
                    combos: {
                        ...current.combos,
                        [slot.id]: picked.filter((id) => id !== variantId),
                    },
                };
            }

            if (slot.max === 1) {
                return {
                    ...current,
                    combos: { ...current.combos, [slot.id]: [variantId] },
                };
            }

            if (picked.length >= slot.max) {
                return current;
            }

            return {
                ...current,
                combos: {
                    ...current.combos,
                    [slot.id]: [...picked, variantId],
                },
            };
        });
    };

    const send = () =>
        onSend(
            rows.map((row) => ({
                variant_id: row.variant.id,
                quantity: row.quantity,
                note: allowRemark
                    ? [row.note.trim(), remark.trim()]
                          .filter((text) => text !== '')
                          .join(' · ') || null
                    : null,
                ...(row.modifierOptionIds.length > 0
                    ? { modifier_option_ids: row.modifierOptionIds }
                    : {}),
                ...(Object.keys(row.comboSelections).length > 0
                    ? { combo_selections: row.comboSelections }
                    : {}),
            })),
            clearCart,
        );

    const cartDetails = (
        <>
            {tableLayout && rows.length === 0 && (
                <p className="rounded-lg bg-muted/55 p-4 text-sm text-muted-foreground">
                    {text.emptyCart}
                </p>
            )}
            {rows.length > 0 && (
                <div
                    className={
                        tableLayout
                            ? 'flex min-h-0 flex-1 flex-col divide-y overflow-y-auto'
                            : 'flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto'
                    }
                >
                    {rows.map((row) => (
                        <div
                            key={row.key}
                            className={
                                tableLayout
                                    ? 'flex items-center justify-between gap-2 py-2'
                                    : 'flex items-center justify-between gap-2'
                            }
                        >
                            <div className="flex min-w-0 flex-col">
                                <span className="truncate text-sm">
                                    {row.item}
                                    {row.variant.name !== 'Regular' && (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {row.variant.name}
                                        </span>
                                    )}
                                </span>
                                {row.summary.length > 0 && (
                                    <span className="truncate text-xs text-muted-foreground">
                                        {row.summary.join(', ')}
                                    </span>
                                )}
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                <Button
                                    size="icon"
                                    variant="outline"
                                    className="min-h-11 min-w-11"
                                    aria-label="Less"
                                    onClick={() =>
                                        change(row.key, row.quantity - 1)
                                    }
                                >
                                    −
                                </Button>
                                <span className="w-6 text-center tabular-nums">
                                    {row.quantity}
                                </span>
                                <Button
                                    size="icon"
                                    variant="outline"
                                    className="min-h-11 min-w-11"
                                    aria-label="More"
                                    disabled={
                                        row.quantity >=
                                        (maxQuantity ?? Infinity)
                                    }
                                    onClick={() =>
                                        change(row.key, row.quantity + 1)
                                    }
                                >
                                    +
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>
            )}
            {maxQuantity !== undefined &&
                rows.some((row) => row.quantity >= maxQuantity) && (
                    <p role="status" className="text-sm">
                        One sale takes up to {maxQuantity} of an item. Save
                        another sale for more.
                    </p>
                )}
            {allowRemark && rows.length > 0 && (
                <Input
                    placeholder={
                        locale === 'ms'
                            ? 'Nota untuk dapur (pilihan)'
                            : locale === 'zh'
                              ? '厨房备注（可选）'
                              : 'Note for the kitchen (optional)'
                    }
                    maxLength={200}
                    value={remark}
                    onChange={(event) => setRemark(event.target.value)}
                />
            )}
            {payFirst && rows.length > 0 && (
                <p className="text-sm text-muted-foreground">{text.payFirst}</p>
            )}
            <Button
                size="lg"
                className={
                    tableLayout
                        ? 'h-auto min-h-11 justify-between gap-2 py-2 whitespace-normal'
                        : 'min-h-11'
                }
                disabled={rows.length === 0 || sending}
                focusableWhenDisabled
                onClick={send}
            >
                <span className="flex items-center gap-2 text-start">
                    {sending && <Spinner data-icon="inline-start" />}
                    {payFirst
                        ? text.placeOrder
                        : locale === 'ms'
                          ? 'Hantar pesanan'
                          : locale === 'zh'
                            ? '提交订单'
                            : 'Send order'}
                </span>
                {!tableLayout && '·'}
                <span className="shrink-0 tabular-nums">
                    <MoneyText
                        amount={payable.toFixed(2)}
                        currency={currency}
                    />
                </span>
                {!tableLayout && serviceChargeLabel}
            </Button>
            {tableLayout && serviceChargeLabel && (
                <p className="text-center text-xs text-muted-foreground">
                    {serviceChargeLabel}
                </p>
            )}
        </>
    );

    return (
        <div
            className={
                tableLayout
                    ? 'flex flex-1 flex-col gap-5 lg:grid lg:grid-cols-3 lg:items-start lg:gap-6 lg:px-4 lg:py-7'
                    : 'flex flex-col gap-4 p-4 pb-56'
            }
        >
            <section
                className={
                    tableLayout
                        ? 'flex min-w-0 flex-1 flex-col gap-3 px-4 pt-4 pb-2 sm:gap-4 sm:pt-7 lg:col-span-2 lg:p-0'
                        : 'flex flex-col gap-4'
                }
            >
                {tableLayout && (
                    <h2 className="font-heading text-lg font-semibold sm:text-2xl">
                        {categories.length === 1 && category
                            ? localizedName(
                                  category.name,
                                  category.translations,
                                  locale,
                              )
                            : text.menu}
                    </h2>
                )}
                {categories.length > (tableLayout ? 1 : 0) && (
                    <nav
                        aria-label={tableLayout ? text.menu : undefined}
                        className="flex gap-2 overflow-x-auto p-1"
                    >
                        {categories.map((row) => (
                            <Button
                                key={row.id}
                                size="lg"
                                className={
                                    tableLayout
                                        ? 'min-h-11 rounded-full px-4'
                                        : 'min-h-11 shrink-0'
                                }
                                variant={
                                    row.id === category?.id
                                        ? 'default'
                                        : 'outline'
                                }
                                aria-pressed={row.id === category?.id}
                                onClick={() => setCategoryId(row.id)}
                            >
                                {localizedName(
                                    row.name,
                                    row.translations,
                                    locale,
                                )}
                            </Button>
                        ))}
                    </nav>
                )}

                {tableLayout && !category?.items.length && (
                    <Empty className="border bg-card">
                        <EmptyHeader>
                            <EmptyMedia variant="icon">
                                <Utensils aria-hidden />
                            </EmptyMedia>
                            <EmptyTitle>{text.emptyMenu}</EmptyTitle>
                        </EmptyHeader>
                    </Empty>
                )}
                <div
                    className={
                        tableLayout
                            ? 'grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4'
                            : 'flex flex-col gap-4'
                    }
                >
                    {category?.items.map((item) => {
                        const displayName = localizedName(
                            item.name,
                            item.translations,
                            locale,
                        );
                        const displayDescription = localizedDescription(
                            item.description,
                            item.translations,
                            locale,
                        );

                        return (
                            <Card
                                key={item.id}
                                className={
                                    tableLayout
                                        ? 'min-w-0 pt-0 shadow-xs max-sm:grid max-sm:grid-cols-3 max-sm:gap-x-3 max-sm:gap-y-0 max-sm:p-3'
                                        : undefined
                                }
                            >
                                {tableLayout && (
                                    <div className="relative grid aspect-video place-items-center overflow-hidden bg-muted text-muted-foreground max-sm:col-start-3 max-sm:row-span-2 max-sm:row-start-1 max-sm:aspect-square max-sm:w-full max-sm:max-w-24 max-sm:self-center max-sm:justify-self-end max-sm:rounded-lg">
                                        <Utensils
                                            className="size-8"
                                            aria-hidden
                                        />
                                        {item.imageUrl && (
                                            <img
                                                src={item.imageUrl}
                                                alt=""
                                                loading="lazy"
                                                className="absolute inset-0 size-full object-cover"
                                                onError={(event) => {
                                                    event.currentTarget.hidden = true;
                                                }}
                                            />
                                        )}
                                    </div>
                                )}
                                <CardHeader
                                    className={
                                        tableLayout
                                            ? 'flex-1 max-sm:col-span-2 max-sm:col-start-1 max-sm:row-start-1 max-sm:self-end max-sm:px-0'
                                            : 'flex flex-row items-center gap-3'
                                    }
                                >
                                    {!tableLayout && item.imageUrl && (
                                        <img
                                            src={item.imageUrl}
                                            alt=""
                                            loading="lazy"
                                            className="size-20 shrink-0 rounded-lg object-cover"
                                        />
                                    )}
                                    <div className="flex min-w-0 flex-col gap-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <CardTitle
                                                className={
                                                    tableLayout
                                                        ? 'text-base font-semibold wrap-break-word sm:text-lg'
                                                        : 'text-lg wrap-break-word'
                                                }
                                            >
                                                {tableLayout ? (
                                                    <h3>{displayName}</h3>
                                                ) : (
                                                    displayName
                                                )}
                                            </CardTitle>
                                            {item.isCombo && (
                                                <Badge variant="secondary">
                                                    {tableLayout
                                                        ? text.combo
                                                        : 'Combo'}
                                                </Badge>
                                            )}
                                        </div>
                                        {displayDescription && (
                                            <p
                                                className={
                                                    tableLayout
                                                        ? 'text-sm text-muted-foreground max-sm:line-clamp-2 max-sm:text-xs'
                                                        : 'text-sm text-muted-foreground'
                                                }
                                            >
                                                {displayDescription}
                                            </p>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent
                                    className={
                                        tableLayout
                                            ? 'flex flex-col gap-2 max-sm:col-span-2 max-sm:col-start-1 max-sm:row-start-2 max-sm:px-0 max-sm:pt-1.5'
                                            : 'flex flex-wrap gap-2'
                                    }
                                >
                                    {item.variants.map((variant) => (
                                        <Button
                                            key={variant.id}
                                            size="lg"
                                            variant={
                                                tableLayout && !variant.soldOut
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                            className={
                                                tableLayout
                                                    ? 'h-auto min-h-11 justify-between gap-2 py-2 whitespace-normal'
                                                    : 'min-h-11 gap-2'
                                            }
                                            disabled={variant.soldOut}
                                            onClick={() =>
                                                handleVariantTap(item, variant)
                                            }
                                        >
                                            <span
                                                className={
                                                    tableLayout
                                                        ? variant.name ===
                                                              'Regular' &&
                                                          !variant.soldOut
                                                            ? 'sr-only sm:not-sr-only'
                                                            : 'min-w-0 text-start wrap-break-word'
                                                        : undefined
                                                }
                                            >
                                                {variant.name === 'Regular'
                                                    ? tableLayout
                                                        ? variant.soldOut
                                                            ? text.soldOut
                                                            : text.add
                                                        : displayName
                                                    : variant.name}
                                                {tableLayout &&
                                                    variant.soldOut &&
                                                    variant.name !==
                                                        'Regular' && (
                                                        <span className="block text-xs">
                                                            {text.soldOut}
                                                        </span>
                                                    )}
                                                {tableLayout && (
                                                    <span className="sr-only">
                                                        {' '}
                                                        · {displayName}
                                                    </span>
                                                )}
                                            </span>
                                            <span
                                                className={
                                                    tableLayout &&
                                                    variant.name ===
                                                        'Regular' &&
                                                    !variant.soldOut
                                                        ? 'flex min-w-0 flex-1 items-center justify-between gap-2 tabular-nums sm:flex-none'
                                                        : 'flex shrink-0 items-center gap-2 tabular-nums'
                                                }
                                            >
                                                <MoneyText
                                                    amount={variant.price}
                                                    currency={currency}
                                                />
                                                {tableLayout &&
                                                    !variant.soldOut && (
                                                        <Plus
                                                            data-icon="inline-end"
                                                            className="text-primary"
                                                            aria-hidden
                                                        />
                                                    )}
                                            </span>
                                            {variant.soldOut &&
                                                !tableLayout && (
                                                    <Badge variant="secondary">
                                                        Sold out
                                                    </Badge>
                                                )}
                                        </Button>
                                    ))}
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
            </section>

            <Dialog
                open={customizing !== null}
                onOpenChange={(open) => !open && setCustomizing(null)}
            >
                <DialogContent className="max-h-[85svh] overflow-y-auto sm:max-w-md">
                    {customizing !== null && (
                        <>
                            <DialogHeader>
                                <DialogTitle>
                                    {customizing.item.name}
                                    {customizing.variant.name !== 'Regular'
                                        ? ` · ${customizing.variant.name}`
                                        : ''}
                                </DialogTitle>
                                <DialogDescription>
                                    Choose your options before adding to the
                                    order.
                                </DialogDescription>
                            </DialogHeader>

                            <div className="flex flex-col gap-5 py-2">
                                {(customizing.item.comboSlots ?? []).map(
                                    (slot) => {
                                        const picked =
                                            customizing.combos[slot.id] ?? [];

                                        return (
                                            <div
                                                key={slot.id}
                                                className="flex flex-col gap-2"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-sm font-medium">
                                                        {slot.name}
                                                    </span>
                                                    <Badge
                                                        variant={
                                                            picked.length >=
                                                            slot.min
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {slot.min === slot.max
                                                            ? `Pick ${slot.min}`
                                                            : `Pick ${slot.min}–${slot.max}`}
                                                    </Badge>
                                                </div>
                                                <div className="flex flex-col gap-1.5">
                                                    {slot.options.map(
                                                        (option) => {
                                                            const selected =
                                                                picked.includes(
                                                                    option.variantId,
                                                                );

                                                            return (
                                                                <Button
                                                                    key={
                                                                        option.variantId
                                                                    }
                                                                    type="button"
                                                                    variant={
                                                                        selected
                                                                            ? 'default'
                                                                            : 'outline'
                                                                    }
                                                                    className="min-h-11 justify-between"
                                                                    onClick={() =>
                                                                        toggleComboOption(
                                                                            slot,
                                                                            option.variantId,
                                                                        )
                                                                    }
                                                                >
                                                                    <span className="truncate">
                                                                        {
                                                                            option.name
                                                                        }
                                                                    </span>
                                                                    {Number(
                                                                        option.upcharge,
                                                                    ) > 0 && (
                                                                        <span className="shrink-0 tabular-nums">
                                                                            +
                                                                            <MoneyText
                                                                                amount={
                                                                                    option.upcharge
                                                                                }
                                                                                currency={
                                                                                    currency
                                                                                }
                                                                            />
                                                                        </span>
                                                                    )}
                                                                </Button>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    },
                                )}

                                {(customizing.item.modifierGroups ?? []).map(
                                    (group) => {
                                        const groupTotal = group.options.reduce(
                                            (sum, option) =>
                                                sum +
                                                (customizing.modifiers[
                                                    option.id
                                                ] ?? 0),
                                            0,
                                        );
                                        const ruleLabel =
                                            group.minSelect > 0
                                                ? group.maxSelect ===
                                                  group.minSelect
                                                    ? `Required · pick ${group.minSelect}`
                                                    : group.maxSelect !== null
                                                      ? `Required · ${group.minSelect}–${group.maxSelect}`
                                                      : `Required · at least ${group.minSelect}`
                                                : group.maxSelect !== null
                                                  ? `Optional · up to ${group.maxSelect}`
                                                  : 'Optional';

                                        return (
                                            <div
                                                key={group.id}
                                                className="flex flex-col gap-2"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="text-sm font-medium">
                                                        {group.name}
                                                    </span>
                                                    <Badge
                                                        variant={
                                                            groupTotal >=
                                                            group.minSelect
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {ruleLabel}
                                                    </Badge>
                                                </div>
                                                {group.freeIncludedCount >
                                                    0 && (
                                                    <p className="text-xs text-muted-foreground">
                                                        First{' '}
                                                        {
                                                            group.freeIncludedCount
                                                        }{' '}
                                                        included at no extra
                                                        charge.
                                                    </p>
                                                )}
                                                <div className="flex flex-col gap-1.5">
                                                    {group.options.map(
                                                        (option) => {
                                                            const count =
                                                                customizing
                                                                    .modifiers[
                                                                    option.id
                                                                ] ?? 0;

                                                            if (
                                                                group.maxPerOption ===
                                                                1
                                                            ) {
                                                                return (
                                                                    <Button
                                                                        key={
                                                                            option.id
                                                                        }
                                                                        type="button"
                                                                        variant={
                                                                            count >
                                                                            0
                                                                                ? 'default'
                                                                                : 'outline'
                                                                        }
                                                                        className="min-h-11 justify-between"
                                                                        onClick={() =>
                                                                            toggleModifier(
                                                                                group,
                                                                                option.id,
                                                                                count >
                                                                                    0
                                                                                    ? -1
                                                                                    : 1,
                                                                            )
                                                                        }
                                                                    >
                                                                        <span className="truncate">
                                                                            {
                                                                                option.name
                                                                            }
                                                                        </span>
                                                                        {Number(
                                                                            option.priceDelta,
                                                                        ) >
                                                                            0 && (
                                                                            <span className="shrink-0 tabular-nums">
                                                                                +
                                                                                <MoneyText
                                                                                    amount={
                                                                                        option.priceDelta
                                                                                    }
                                                                                    currency={
                                                                                        currency
                                                                                    }
                                                                                />
                                                                            </span>
                                                                        )}
                                                                    </Button>
                                                                );
                                                            }

                                                            return (
                                                                <div
                                                                    key={
                                                                        option.id
                                                                    }
                                                                    className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2"
                                                                >
                                                                    <div className="flex min-w-0 flex-col">
                                                                        <span className="truncate text-sm font-medium">
                                                                            {
                                                                                option.name
                                                                            }
                                                                        </span>
                                                                        {Number(
                                                                            option.priceDelta,
                                                                        ) >
                                                                            0 && (
                                                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                                                +
                                                                                <MoneyText
                                                                                    amount={
                                                                                        option.priceDelta
                                                                                    }
                                                                                    currency={
                                                                                        currency
                                                                                    }
                                                                                />
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                    <div className="flex shrink-0 items-center gap-2">
                                                                        <Button
                                                                            type="button"
                                                                            size="icon"
                                                                            variant="outline"
                                                                            className="size-11"
                                                                            aria-label={`Remove ${option.name}`}
                                                                            disabled={
                                                                                count <=
                                                                                0
                                                                            }
                                                                            onClick={() =>
                                                                                toggleModifier(
                                                                                    group,
                                                                                    option.id,
                                                                                    -1,
                                                                                )
                                                                            }
                                                                        >
                                                                            −
                                                                        </Button>
                                                                        <span className="w-6 text-center text-sm tabular-nums">
                                                                            {
                                                                                count
                                                                            }
                                                                        </span>
                                                                        <Button
                                                                            type="button"
                                                                            size="icon"
                                                                            variant="outline"
                                                                            className="size-11"
                                                                            aria-label={`Add ${option.name}`}
                                                                            disabled={
                                                                                count >=
                                                                                    group.maxPerOption ||
                                                                                (group.maxSelect !==
                                                                                    null &&
                                                                                    groupTotal >=
                                                                                        group.maxSelect)
                                                                            }
                                                                            onClick={() =>
                                                                                toggleModifier(
                                                                                    group,
                                                                                    option.id,
                                                                                    1,
                                                                                )
                                                                            }
                                                                        >
                                                                            +
                                                                        </Button>
                                                                    </div>
                                                                </div>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    },
                                )}

                                {allowRemark && (
                                    <Input
                                        placeholder="Item note (optional)"
                                        maxLength={200}
                                        value={customizing.note}
                                        onChange={(event) =>
                                            setCustomizing((current) =>
                                                current === null
                                                    ? null
                                                    : {
                                                          ...current,
                                                          note: event.target
                                                              .value,
                                                      },
                                            )
                                        }
                                    />
                                )}
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    size="lg"
                                    className="min-h-11 w-full"
                                    disabled={!customizingValid(customizing)}
                                    onClick={confirmCustomizing}
                                >
                                    Add to order ·{' '}
                                    <MoneyText
                                        amount={customizingUnitPrice(
                                            customizing,
                                        ).toFixed(2)}
                                        currency={currency}
                                    />
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>

            <div
                className={
                    tableLayout
                        ? 'sticky top-6 hidden max-h-[85dvh] flex-col gap-3 rounded-xl border bg-card p-4 shadow-sm lg:flex'
                        : 'fixed inset-x-0 bottom-0 flex max-h-[45svh] flex-col gap-3 border-t bg-background p-4'
                }
            >
                {tableLayout && (
                    <div className="flex items-center gap-2">
                        <ShoppingBag
                            className="size-5 text-primary"
                            aria-hidden
                        />
                        <h2 className="font-heading text-base font-semibold">
                            {text.order}
                        </h2>
                        <Badge
                            variant="secondary"
                            aria-live="polite"
                            className="tabular-nums"
                        >
                            {itemCount}
                        </Badge>
                    </div>
                )}
                {cartDetails}
            </div>
            {tableLayout && (
                <Sheet open={reviewing} onOpenChange={setReviewing}>
                    {(rows.length > 0 || reviewing) && (
                        <div className="sticky bottom-0 z-10 border-t bg-card px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-sm lg:hidden">
                            <SheetTrigger
                                render={
                                    <Button
                                        size="lg"
                                        className="min-h-12 w-full justify-between px-3"
                                    />
                                }
                            >
                                <span className="flex items-center gap-2">
                                    <ShoppingBag aria-hidden />
                                    {text.viewOrder}
                                    <span
                                        className="rounded-full bg-primary-foreground/15 px-2 tabular-nums"
                                        aria-live="polite"
                                    >
                                        {itemCount}
                                    </span>
                                </span>
                                <span className="tabular-nums">
                                    <MoneyText
                                        amount={payable.toFixed(2)}
                                        currency={currency}
                                    />
                                </span>
                            </SheetTrigger>
                        </div>
                    )}
                    <SheetContent
                        side="bottom"
                        className="max-h-[85dvh] gap-0 overflow-y-auto rounded-t-2xl"
                        lang={locale}
                    >
                        <SheetHeader className="border-b pe-14">
                            <SheetTitle>{text.order}</SheetTitle>
                        </SheetHeader>
                        <div className="flex min-h-0 flex-col gap-3 p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                            {cartDetails}
                        </div>
                    </SheetContent>
                </Sheet>
            )}
        </div>
    );
}
