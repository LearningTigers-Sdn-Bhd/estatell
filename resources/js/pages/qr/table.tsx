import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { QrCheckCard } from '@/components/pms/qr/qr-check-card';
import type { QrOpenCheck } from '@/components/pms/qr/qr-check-card';
import { QrLanguageSwitcher, QrMenu } from '@/components/pms/qr/qr-menu';
import type { QrCategory, QrLine, QrLocale } from '@/components/pms/qr/qr-menu';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { orders as tableOrders, promo as tablePromo } from '@/routes/qr/table';
import { start as tablePayStart } from '@/routes/qr/table/pay';

type Props = {
    token: string;
    status: 'active' | 'revoked' | 'expired' | 'locked';
    property: string;
    logoUrl: string | null;
    outlet: string;
    table: string;
    currency: App.Data.Property.CurrencyData | null;
    allowRemark: boolean;
    serviceChargeRate: string | null;
    categories: QrCategory[];
    openCheck: QrOpenCheck | null;
};

const closedMessage: Record<Exclude<Props['status'], 'active'>, string> = {
    revoked:
        'This table code was replaced or the table is settled. Ask the team for a new one.',
    expired: 'This table code has expired. Ask the team for a new one.',
    locked: 'This code is locked. Ask the team for help.',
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
        <>
            <Head title={`${property} · ${table}`} />
            <header className="sticky top-0 z-10 flex items-center justify-between gap-3 border-b bg-background p-4">
                <div className="flex min-w-0 items-center gap-3">
                    {logoUrl !== null && (
                        <img
                            src={logoUrl}
                            alt={property}
                            className="size-12 shrink-0 object-contain"
                        />
                    )}
                    <div className="flex min-w-0 flex-col">
                        <p className="truncate text-sm text-muted-foreground">
                            {outlet}
                        </p>
                        <h1 className="text-xl font-semibold">Table {table}</h1>
                    </div>
                </div>
                {status === 'active' && (
                    <QrLanguageSwitcher
                        locale={locale}
                        onChange={changeLocale}
                    />
                )}
            </header>

            {status !== 'active' ? (
                <Card className="m-4">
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
                            locale={locale}
                        />
                    )}
                    <QrMenu
                        categories={categories}
                        currency={currency}
                        allowRemark={allowRemark}
                        serviceChargeRate={serviceChargeRate}
                        sending={sending}
                        locale={locale}
                        onSend={(lines: QrLine[], clearCart: () => void) => {
                            setSending(true);
                            router.post(
                                tableOrders.url({ token }),
                                { lines },
                                {
                                    onSuccess: clearCart,
                                    onFinish: () => setSending(false),
                                },
                            );
                        }}
                    />
                </>
            )}
        </>
    );
}
