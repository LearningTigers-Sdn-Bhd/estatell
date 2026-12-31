import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    BadgePercent,
    CalendarClock,
    ClipboardList,
    Pencil,
    BedDouble,
    Building2,
    CalendarPlus,
    HandCoins,
    Landmark,
    Mail,
    Moon,
    Phone,
    Receipt,
    Scale,
    StickyNote,
    ChartPie,
    User,
    UserRound,
    UserCheck,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { AgentBillBreakdown } from '@/components/pms/payments/agent-bill-breakdown';
import { PaymentScheduleList } from '@/components/pms/payments/payment-schedule-list';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { show as showCompany } from '@/routes/finance/city-ledger/companies';
import { show as showGuest } from '@/routes/guests';
import { folio as folioTab } from '@/routes/reservations';

type Reservation = App.Data.Reservations.ReservationData;
type Money = App.Data.Reservations.ReservationMoneyData;

function Row({
    icon: Icon,
    label,
    children,
}: {
    icon: LucideIcon;
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="flex items-baseline justify-between gap-3 text-sm">
            <dt className="flex shrink-0 items-center gap-2 text-muted-foreground">
                <Icon aria-hidden className="size-4 shrink-0 self-center" />
                {label}
            </dt>
            <dd className="min-w-0 text-right wrap-break-word">{children}</dd>
        </div>
    );
}

/**
 * Who pays the taxes collected at check-in, "(this booking)" when Edit group overrides the company's default, then their
 * names: two at most, then "+N" with the full list in a tooltip.
 */
function CollectedTaxes({
    value,
}: {
    value: App.Data.Reservations.CollectedTaxesData;
}) {
    const payer = value.companyPays
        ? `${value.companyName ?? 'Company'} pays`
        : 'Guest pays';
    const names =
        value.taxes.length <= 2 ? (
            value.taxes.join(', ')
        ) : (
            <Tooltip>
                <TooltipTrigger
                    render={
                        <span
                            tabIndex={0}
                            className="underline decoration-dotted underline-offset-2"
                        />
                    }
                >
                    {value.taxes[0]} +{value.taxes.length - 1}
                </TooltipTrigger>
                <TooltipContent>
                    <ul>
                        {value.taxes.map((tax) => (
                            <li key={tax}>{tax}</li>
                        ))}
                    </ul>
                </TooltipContent>
            </Tooltip>
        );

    return (
        <>
            {payer}
            {value.bookingPayer !== null && (
                <span className="text-muted-foreground"> (this booking)</span>
            )}
            <span className="text-muted-foreground"> · {names}</span>
        </>
    );
}

/**
 * The side card of the reservation page: the booker, the money figures and the booking details.
 * The stay dates, Ref, source and Ext. ref sit in the page header, so they are not repeated here.
 * Phone, email and the link to the guest are sent only to staff who may view guests.
 */
export function ReservationSummary({
    reservation,
    money,
    paymentSchedule = null,
    agentBill = null,
    proofsWaiting = 0,
    canViewCompany,
    onEditDetails,
    currency,
}: {
    reservation: Reservation;
    money: Money;
    paymentSchedule?: App.Data.Reservations.PaymentScheduleData | null;
    agentBill?: App.Data.Reservations.AgentBillData | null;
    /** Proofs the agent sent that staff have not checked; they are reviewed on the Folio tab. */
    proofsWaiting?: number;
    canViewCompany: boolean;
    /** Opens Edit booking details; set for staff who may manage reservations. */
    onEditDetails?: () => void;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const { booker } = reservation;

    return (
        <div className="flex flex-col gap-4">
            {(reservation.groupName !== null ||
                booker.phone ||
                booker.email) && (
                <section
                    aria-label="Booker"
                    className="flex flex-col gap-1.5 ps-3 pt-2 text-sm"
                >
                    {reservation.groupName !== null && (
                        <p className="flex flex-wrap items-center gap-2">
                            <User
                                aria-hidden
                                className="size-4 text-muted-foreground"
                            />
                            <span className="text-muted-foreground">
                                Booker
                            </span>
                            {booker.id !== null ? (
                                <Link
                                    href={showGuest.url({ guest: booker.id })}
                                    className="font-medium underline underline-offset-4"
                                >
                                    {booker.name}
                                </Link>
                            ) : (
                                <span className="font-medium">
                                    {booker.name}
                                </span>
                            )}
                        </p>
                    )}
                    {booker.phone && (
                        <p className="flex items-center gap-2">
                            <Phone
                                aria-hidden
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                            {booker.phone}
                        </p>
                    )}
                    {booker.email && (
                        <p className="flex items-center gap-2 break-all">
                            <Mail
                                aria-hidden
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                            {booker.email}
                        </p>
                    )}
                </section>
            )}
            <Separator />
            <dl className="flex flex-col gap-2">
                <Row icon={Wallet} label="Total">
                    <MoneyText amount={money.total} currency={currency} />
                </Row>
                <Row icon={HandCoins} label="Paid">
                    <MoneyText amount={money.paid} currency={currency} />
                </Row>
                {Number(money.billedToCompany) > 0 && (
                    <Row icon={Landmark} label="Billed to company">
                        <MoneyText
                            amount={money.billedToCompany}
                            currency={currency}
                        />
                    </Row>
                )}
                <Row
                    icon={Scale}
                    label={money.isCredit ? 'Credit' : 'Still to pay'}
                >
                    <span
                        className={cn(
                            'font-semibold',
                            !money.isCredit &&
                                Number(money.stillToPay) > 0 &&
                                'text-destructive',
                        )}
                    >
                        <MoneyText
                            amount={money.stillToPay}
                            currency={currency}
                        />
                    </span>
                </Row>
            </dl>
            {(paymentSchedule !== null || proofsWaiting > 0) && (
                <>
                    <Separator />
                    <section className="flex flex-col gap-2">
                        <h2 className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <CalendarClock aria-hidden className="size-4" />
                            Payment schedule
                        </h2>
                        {agentBill !== null && (
                            <AgentBillBreakdown
                                bill={agentBill}
                                agentLabel="Agent pays"
                                currency={currency}
                            />
                        )}
                        {paymentSchedule !== null && (
                            <PaymentScheduleList
                                schedule={paymentSchedule}
                                currency={currency}
                            />
                        )}
                        {proofsWaiting > 0 && (
                            <Link
                                href={folioTab({ reservation: reservation.id })}
                                className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-muted/50"
                            >
                                <span className="flex items-center gap-2">
                                    <span
                                        aria-hidden
                                        className="size-2 rounded-full bg-info"
                                    />
                                    {proofsWaiting === 1
                                        ? '1 proof to check'
                                        : `${proofsWaiting} proofs to check`}
                                </span>
                                <span className="flex items-center gap-1 font-medium">
                                    Review
                                    <ArrowRight
                                        aria-hidden
                                        className="size-4"
                                    />
                                </span>
                            </Link>
                        )}
                    </section>
                </>
            )}
            <Separator />
            <div className="flex min-h-7 items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                    <ClipboardList aria-hidden className="size-4" />
                    Booking details
                </h2>
                {onEditDetails && (
                    <Button
                        variant="outline"
                        size="sm"
                        aria-label="Edit booking details"
                        onClick={onEditDetails}
                    >
                        <Pencil data-icon="inline-start" />
                        Edit
                    </Button>
                )}
            </div>
            <dl className="flex flex-col gap-2">
                <Row icon={BedDouble} label="Units">
                    <span className="tabular-nums">
                        {reservation.unitCount}
                    </span>
                </Row>
                <Row
                    icon={Moon}
                    label={
                        reservation.stayLabel === null ? 'Room nights' : 'Stay'
                    }
                >
                    <span className="tabular-nums">
                        {reservation.stayLabel ?? reservation.roomNights}
                    </span>
                </Row>
                {reservation.unitCount > 1 && (
                    <Row icon={Receipt} label="Billing">
                        {reservation.billingModeLabel}
                    </Row>
                )}
                {reservation.collectedTaxes && (
                    <Row icon={BadgePercent} label="Taxes at check-in">
                        <CollectedTaxes value={reservation.collectedTaxes} />
                    </Row>
                )}
                <Row icon={Building2} label="Company">
                    {reservation.companyId === null ? (
                        <span className="text-muted-foreground">None</span>
                    ) : canViewCompany ? (
                        <Link
                            href={showCompany.url({
                                company: reservation.companyId,
                            })}
                            className="underline underline-offset-2"
                        >
                            {reservation.companyName}
                        </Link>
                    ) : (
                        reservation.companyName
                    )}
                </Row>
                <Row icon={UserCheck} label="Sales person">
                    {reservation.salesPersonName ?? (
                        <span className="text-muted-foreground">None</span>
                    )}
                </Row>
                {reservation.marketSegmentName && (
                    <Row icon={ChartPie} label="Market segment">
                        {reservation.marketSegmentName}
                    </Row>
                )}
                <Row icon={CalendarPlus} label="Booked on">
                    <DateText date={reservation.bookedOn} />
                </Row>
                <Row icon={UserRound} label="Created by">
                    {reservation.createdBy ?? 'System'}
                </Row>
            </dl>
            {reservation.notes && (
                <section className="flex h-32 flex-col gap-1 rounded-xl border p-3">
                    <h2 className="flex items-center gap-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        <StickyNote aria-hidden className="size-4" />
                        Notes
                    </h2>
                    <p className="min-h-0 flex-1 overflow-y-auto text-sm whitespace-pre-line">
                        {reservation.notes}
                    </p>
                </section>
            )}
        </div>
    );
}
