import { router } from '@inertiajs/react';
import { CreditCard, Receipt, Tag, X } from 'lucide-react';
import { useState } from 'react';
import { MoneyText } from '@/components/pms/money-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { QrLocale } from './qr-menu';

export type QrOpenCheck = {
    id: number;
    orderNumber: string | null;
    subtotal: string;
    discountTotal: string;
    serviceChargeTotal: string;
    taxTotal: string;
    grandTotal: string;
    promoCode: string | null;
    canPayOnline: boolean;
    awaitingPayment: boolean;
    tippingEnabled: boolean;
    tipPresets: number[];
    discounts: { name: string; amount: string }[];
    lines: {
        id: number;
        name: string;
        quantity: string;
        lineTotal: string;
        status: string;
        modifiers: string[];
    }[];
};

const CHECKOUT_SRC = 'https://checkout.razorpay.com/v1/checkout.js';

function loadCheckout(): Promise<void> {
    if (window.Razorpay) {
        return Promise.resolve();
    }

    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = CHECKOUT_SRC;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('checkout script'));
        document.head.appendChild(script);
    });
}

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

const LABELS: Record<
    QrLocale,
    {
        yourBill: string;
        awaitingPayment: string;
        kitchenAfterPayment: string;
        payAtCounter: string;
        counterFallback: string;
        refreshPayment: string;
        subtotal: string;
        discounts: string;
        serviceCharge: string;
        tax: string;
        total: string;
        promoPlaceholder: string;
        apply: string;
        tipHeading: string;
        noTip: string;
        payNow: string;
        paying: string;
    }
> = {
    en: {
        yourBill: 'Your current bill',
        awaitingPayment: 'Order awaiting payment',
        kitchenAfterPayment:
            'The kitchen will receive your order once you’ve paid.',
        payAtCounter: 'Pay at the counter. Tell the cashier your table number.',
        counterFallback:
            'If online payment is unavailable, pay at the counter with your table number.',
        refreshPayment: 'Check payment status',
        subtotal: 'Subtotal',
        discounts: 'Discounts',
        serviceCharge: 'Service charge',
        tax: 'Tax',
        total: 'Total',
        promoPlaceholder: 'Promo code',
        apply: 'Apply',
        tipHeading: 'Add a tip for the team (optional)',
        noTip: 'No tip',
        payNow: 'Pay online now',
        paying: 'Opening payment…',
    },
    ms: {
        yourBill: 'Bil semasa anda',
        awaitingPayment: 'Pesanan menunggu bayaran',
        kitchenAfterPayment:
            'Dapur akan menerima pesanan anda selepas bayaran dibuat.',
        payAtCounter:
            'Bayar di kaunter dan beritahu juruwang nombor meja anda.',
        counterFallback:
            'Jika bayaran dalam talian tidak tersedia, bayar di kaunter dengan nombor meja anda.',
        refreshPayment: 'Semak status bayaran',
        subtotal: 'Subjumlah',
        discounts: 'Diskaun',
        serviceCharge: 'Caj perkhidmatan',
        tax: 'Cukai',
        total: 'Jumlah',
        promoPlaceholder: 'Kod promosi',
        apply: 'Guna',
        tipHeading: 'Tip untuk pasukan (pilihan)',
        noTip: 'Tiada tip',
        payNow: 'Bayar dalam talian',
        paying: 'Membuka pembayaran…',
    },
    zh: {
        yourBill: '当前账单',
        awaitingPayment: '订单待付款',
        kitchenAfterPayment: '付款后，订单将送往厨房。',
        payAtCounter: '请到柜台付款，并告知收银员您的桌号。',
        counterFallback: '如无法在线支付，请告知收银员桌号并在柜台付款。',
        refreshPayment: '查看付款状态',
        subtotal: '小计',
        discounts: '优惠',
        serviceCharge: '服务费',
        tax: '税费',
        total: '合计',
        promoPlaceholder: '输入优惠码',
        apply: '使用',
        tipHeading: '给服务团队小费（可选）',
        noTip: '无小费',
        payNow: '立即在线支付',
        paying: '正在打开支付…',
    },
};

/**
 * Displays a seated Table QR or Room QR guest's open bill, lets them apply a promo code, optionally choose a tip,
 * and settle online via Curlec Checkout (FPX, DuitNow QR, Card, Malaysian e-Wallets).
 */
export function QrCheckCard({
    check,
    currency,
    promoUrl,
    payStartUrl,
    outletId,
    payFirst = false,
    locale = 'en',
}: {
    check: QrOpenCheck;
    currency: App.Data.Property.CurrencyData | null;
    promoUrl: string;
    payStartUrl: string;
    outletId?: number;
    payFirst?: boolean;
    locale?: QrLocale;
}) {
    const t = LABELS[locale];
    const [code, setCode] = useState(check.promoCode ?? '');
    const [applyingPromo, setApplyingPromo] = useState(false);
    const [tipAmount, setTipAmount] = useState('0.00');
    const [paying, setPaying] = useState(false);
    const [payError, setPayError] = useState<string | null>(null);

    const billTotal = Number(check.grandTotal);
    const tipNum = Math.max(0, Number(tipAmount) || 0);
    const totalWithTip = (billTotal + tipNum).toFixed(2);

    function submitPromo(nextCode: string) {
        setApplyingPromo(true);
        router.post(
            promoUrl,
            {
                code: nextCode.trim() || null,
                ...(outletId !== undefined ? { outlet_id: outletId } : {}),
            },
            {
                preserveScroll: true,
                onFinish: () => setApplyingPromo(false),
            },
        );
    }

    async function startPay() {
        setPaying(true);
        setPayError(null);

        try {
            const response = await fetch(payStartUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    ...(outletId !== undefined ? { outlet_id: outletId } : {}),
                    tip_amount: tipNum > 0 ? tipNum.toFixed(2) : undefined,
                }),
            });
            const body = (await response.json()) as {
                key?: string;
                order_id?: string;
                amount?: number;
                currency?: string;
                name?: string;
                callback_url?: string;
                message?: string;
            };

            if (!response.ok || !body.order_id || !body.key) {
                throw new Error(
                    body.message ?? 'Online payment is unavailable right now.',
                );
            }

            await loadCheckout();

            const checkout = new window.Razorpay!({
                key: body.key,
                order_id: body.order_id,
                amount: body.amount,
                currency: body.currency,
                name: body.name,
                redirect: true,
                callback_url: body.callback_url,
                modal: { ondismiss: () => setPaying(false) },
            });
            checkout.open();
        } catch (err) {
            setPaying(false);
            setPayError(
                err instanceof Error
                    ? err.message
                    : 'Could not open payment checkout.',
            );
        }
    }

    return (
        <Card className="mx-4 mt-4 border-primary/25 bg-card">
            <CardHeader className="flex flex-row items-center justify-between gap-2 pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <Receipt className="size-4 text-primary" aria-hidden />
                    {check.awaitingPayment ? t.awaitingPayment : t.yourBill}
                </CardTitle>
                <span className="font-heading text-lg font-semibold tabular-nums">
                    <MoneyText amount={check.grandTotal} currency={currency} />
                </span>
            </CardHeader>
            <CardContent className="flex flex-col gap-3">
                {check.awaitingPayment && (
                    <p className="text-sm text-muted-foreground">
                        {t.kitchenAfterPayment}
                    </p>
                )}
                {(payFirst || check.awaitingPayment) && !check.canPayOnline && (
                    <p className="font-medium">{t.payAtCounter}</p>
                )}
                <ul className="flex flex-col gap-1.5 text-sm">
                    {check.lines.map((line) => (
                        <li
                            key={line.id}
                            className="flex items-baseline justify-between gap-2"
                        >
                            <span className="min-w-0 truncate">
                                {line.quantity}× {line.name}
                                {line.modifiers.length > 0 && (
                                    <span className="text-xs text-muted-foreground">
                                        {' '}
                                        ({line.modifiers.join(', ')})
                                    </span>
                                )}
                            </span>
                            <span className="shrink-0 tabular-nums">
                                <MoneyText
                                    amount={line.lineTotal}
                                    currency={currency}
                                    plain
                                />
                            </span>
                        </li>
                    ))}
                </ul>

                <dl className="flex flex-col gap-1 border-t pt-2.5 text-xs text-muted-foreground tabular-nums">
                    <div className="flex justify-between">
                        <dt>{t.subtotal}</dt>
                        <dd>
                            <MoneyText
                                amount={check.subtotal}
                                currency={currency}
                                plain
                            />
                        </dd>
                    </div>
                    {Number(check.discountTotal) > 0 && (
                        <div className="flex justify-between text-success">
                            <dt>
                                {t.discounts}
                                {check.discounts[0]
                                    ? ` (${check.discounts[0].name})`
                                    : ''}
                            </dt>
                            <dd>
                                -
                                <MoneyText
                                    amount={check.discountTotal}
                                    currency={currency}
                                    plain
                                />
                            </dd>
                        </div>
                    )}
                    {Number(check.serviceChargeTotal) > 0 && (
                        <div className="flex justify-between">
                            <dt>{t.serviceCharge}</dt>
                            <dd>
                                <MoneyText
                                    amount={check.serviceChargeTotal}
                                    currency={currency}
                                    plain
                                />
                            </dd>
                        </div>
                    )}
                    {Number(check.taxTotal) > 0 && (
                        <div className="flex justify-between">
                            <dt>{t.tax}</dt>
                            <dd>
                                <MoneyText
                                    amount={check.taxTotal}
                                    currency={currency}
                                    plain
                                />
                            </dd>
                        </div>
                    )}
                </dl>

                <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                    {check.promoCode ? (
                        <Badge
                            variant="secondary"
                            className="gap-1.5 bg-success/10 text-success"
                        >
                            <Tag className="size-3" aria-hidden />
                            {check.promoCode}
                            <button
                                type="button"
                                aria-label="Remove promo code"
                                onClick={() => {
                                    setCode('');
                                    submitPromo('');
                                }}
                                className="ms-1 rounded-sm hover:opacity-80"
                            >
                                <X className="size-3" />
                            </button>
                        </Badge>
                    ) : (
                        <form
                            className="flex flex-1 items-center gap-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                submitPromo(code);
                            }}
                        >
                            <Input
                                value={code}
                                placeholder={t.promoPlaceholder}
                                maxLength={40}
                                className="h-10 uppercase"
                                onChange={(event) =>
                                    setCode(event.target.value)
                                }
                            />
                            <Button
                                type="submit"
                                variant="outline"
                                className="min-h-10 shrink-0"
                                disabled={applyingPromo || code.trim() === ''}
                                focusableWhenDisabled
                            >
                                {applyingPromo && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                {t.apply}
                            </Button>
                        </form>
                    )}
                </div>

                {check.canPayOnline && (
                    <div className="flex flex-col gap-3 border-t pt-3">
                        {check.tippingEnabled && (
                            <div className="flex flex-col gap-2">
                                <span className="text-xs font-medium text-muted-foreground">
                                    {t.tipHeading}
                                </span>
                                <div className="flex flex-wrap gap-1.5">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            tipNum === 0 ? 'default' : 'outline'
                                        }
                                        className="min-h-10"
                                        onClick={() => setTipAmount('0.00')}
                                    >
                                        {t.noTip}
                                    </Button>
                                    {check.tipPresets.map((pct) => {
                                        const presetAmt = (
                                            (billTotal * pct) /
                                            100
                                        ).toFixed(2);
                                        const active = tipAmount === presetAmt;

                                        return (
                                            <Button
                                                key={pct}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    active
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                className="min-h-10 tabular-nums"
                                                onClick={() =>
                                                    setTipAmount(presetAmt)
                                                }
                                            >
                                                {pct}%
                                            </Button>
                                        );
                                    })}
                                </div>
                            </div>
                        )}

                        {payError !== null && (
                            <p
                                role="alert"
                                className="text-xs text-destructive"
                            >
                                {payError}
                            </p>
                        )}

                        <Button
                            type="button"
                            size="lg"
                            className="min-h-12 w-full"
                            disabled={paying}
                            focusableWhenDisabled
                            onClick={startPay}
                        >
                            {paying ? (
                                <Spinner data-icon="inline-start" />
                            ) : (
                                <CreditCard
                                    data-icon="inline-start"
                                    aria-hidden
                                />
                            )}
                            {paying ? (
                                t.paying
                            ) : (
                                <>
                                    {t.payNow} ·{' '}
                                    <MoneyText
                                        amount={totalWithTip}
                                        currency={currency}
                                    />
                                </>
                            )}
                        </Button>
                        {(payFirst || check.awaitingPayment) && (
                            <p className="text-sm text-muted-foreground">
                                {t.counterFallback}
                            </p>
                        )}
                    </div>
                )}
                {check.awaitingPayment && (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={() => router.reload()}
                    >
                        {t.refreshPayment}
                    </Button>
                )}
            </CardContent>
        </Card>
    );
}
