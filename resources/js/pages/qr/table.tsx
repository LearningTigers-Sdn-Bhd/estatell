import { Head, router } from '@inertiajs/react';
import { CircleCheck, Utensils } from 'lucide-react';
import { useState } from 'react';
import { unlessRefused } from '@/components/pms/pos/pos-unless-refused';
import { QrCheckCard } from '@/components/pms/qr/qr-check-card';
import type { QrOpenCheck } from '@/components/pms/qr/qr-check-card';
import { QrLanguageSwitcher, QrMenu } from '@/components/pms/qr/qr-menu';
import type { QrCategory, QrLine, QrLocale } from '@/components/pms/qr/qr-menu';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { orders as tableOrders, promo as tablePromo } from '@/routes/qr/table';
import { start as tablePayStart } from '@/routes/qr/table/pay';

type Props = {
    token: string;
    status: 'active' | 'revoked' | 'expired' | 'locked' | 'paid';
    property: string;
    logoUrl: string | null;
    outlet: string;
    table: string;
    currency: App.Data.Property.CurrencyData | null;
    allowRemark: boolean;
    serviceChargeRate: string | null;
    payFirst: boolean;
    showMenu: boolean;
    categories: QrCategory[];
    openCheck: QrOpenCheck | null;
};

const closedMessage: Record<
    Exclude<Props['status'], 'active' | 'paid'>,
    string
> = {
    revoked:
        'This table code was replaced or the table is settled. Ask the team for a new one.',
    expired: 'This table code has expired. Ask the team for a new one.',
    locked: 'This code is locked. Ask the team for help.',
};

const paymentConfirmation = {
    en: {
        title: 'Payment received',
        body: 'Your table bill is paid. Thank you for dining with us.',
    },
    ms: {
        title: 'Bayaran diterima',
        body: 'Bil meja anda telah dibayar. Terima kasih kerana menjamu selera bersama kami.',
    },
    zh: { title: '付款成功', body: '本桌账单已结清。感谢您的光临。' },
};

export default function QrTable({
    token,
    status,
    property,
    logoUrl,
    outlet,
    table,
    currency,
    allowRemark,
    serviceChargeRate,
    payFirst,
    showMenu,
    categories,
    openCheck,
}: Props) {
    const [sending, setSending] = useState(false);
    const [locale, setLocale] = useState<QrLocale>(() => {
        if (typeof window === 'undefined') {
            return 'en';
        }

        const saved = window.localStorage.getItem('estatell_qr_locale');

        return saved === 'ms' || saved === 'zh' ? saved : 'en';
    });

    function changeLocale(next: QrLocale) {
        setLocale(next);
        window.localStorage.setItem('estatell_qr_locale', next);
    }

    return (
        <div className="flex min-h-svh flex-col bg-muted/35" lang={locale}>
            <Head title={`${property} · ${table}`} />
            <header className="border-b bg-linear-to-br from-auth-accent via-background to-background">
                <div className="mx-auto flex max-w-6xl items-start justify-between gap-2 px-4 py-3 sm:items-center sm:gap-6 sm:px-8 sm:py-6">
                    <div className="flex min-w-0 items-center gap-2 sm:gap-3">
                        <div className="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary sm:size-12">
                            {logoUrl ? (
                                <img
                                    src={logoUrl}
                                    alt=""
                                    className="size-7 object-contain sm:size-10"
                                />
                            ) : (
                                <Utensils className="size-5" aria-hidden />
                            )}
                        </div>
                        <div className="flex min-w-0 flex-col gap-0.5">
                            <h1 className="font-heading text-lg leading-tight font-semibold wrap-break-word sm:text-3xl">
                                {outlet}
                            </h1>
                            {property !== outlet && (
                                <p className="truncate text-xs text-muted-foreground sm:text-sm">
                                    {property}
                                </p>
                            )}
                        </div>
                    </div>
                    <div className="flex shrink-0 flex-col items-end gap-1 sm:flex-row-reverse sm:items-center sm:gap-3">
                        {status === 'active' && (
                            <QrLanguageSwitcher
                                locale={locale}
                                onChange={changeLocale}
                            />
                        )}
                        <Badge variant="secondary">
                            {locale === 'ms'
                                ? `Meja ${table}`
                                : locale === 'zh'
                                  ? `${table} 桌`
                                  : `Table ${table}`}
                        </Badge>
                    </div>
                </div>
            </header>

            <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col sm:px-4">
                {status === 'paid' ? (
                    <Card className="m-4 max-w-xl">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CircleCheck
                                    className="size-5 text-success"
                                    aria-hidden
                                />
                                <h2>{paymentConfirmation[locale].title}</h2>
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {paymentConfirmation[locale].body}
                        </CardContent>
                    </Card>
                ) : status !== 'active' ? (
                    <Card className="m-4 max-w-xl">
                        <CardHeader>
                            <CardTitle>Ordering is closed</CardTitle>
                        </CardHeader>
                        <CardContent>{closedMessage[status]}</CardContent>
                    </Card>
                ) : (
                    <>
                        {openCheck !== null && (
                            <QrCheckCard
                                check={openCheck}
                                currency={currency}
                                promoUrl={tablePromo.url({ token })}
                                payStartUrl={tablePayStart.url({ token })}
                                payFirst={payFirst}
                                locale={locale}
                            />
                        )}
                        {showMenu && (
                            <QrMenu
                                tableLayout
                                payFirst={payFirst}
                                categories={categories}
                                currency={currency}
                                allowRemark={allowRemark}
                                serviceChargeRate={serviceChargeRate}
                                sending={sending}
                                locale={locale}
                                onSend={(
                                    lines: QrLine[],
                                    clearCart: () => void,
                                ) => {
                                    setSending(true);
                                    router.post(
                                        tableOrders.url({ token }),
                                        { lines },
                                        {
                                            onSuccess: unlessRefused(clearCart),
                                            onFinish: () => setSending(false),
                                        },
                                    );
                                }}
                            />
                        )}
                    </>
                )}
            </main>
        </div>
    );
}
