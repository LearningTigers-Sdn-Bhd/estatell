import { Form, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    ArrowRightLeft,
    BadgePercent,
    Banknote,
    ChevronDown,
    CreditCard,
    Diff,
    ExternalLink,
    Info,
    Landmark,
    Lock,
    LockOpen,
    MoreHorizontal,
    PencilLine,
    PanelRightClose,
    PanelRightOpen,
    Plus,
    Printer,
    RotateCcw,
    ReceiptText,
    FileCheck,
    FileText,
    History,
    Split,
    Ticket,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { IssueCreditNoteDialog } from '@/components/pms/city-ledger/issue-credit-note-dialog';
import { ReverseAllocationDialog } from '@/components/pms/city-ledger/reverse-allocation-dialog';
import { useCreditNoteFlow } from '@/components/pms/city-ledger/use-credit-note-flow';
import { EmptyState } from '@/components/pms/empty-state';
import { ApplyDiscountDialog } from '@/components/pms/folio/apply-discount-dialog';
import { CloseFolioDialog } from '@/components/pms/folio/close-folio-dialog';
import { IssueFolioEInvoiceDialog } from '@/components/pms/folio/issue-folio-e-invoice-dialog';
import { FolioRowsTable } from '@/components/pms/folio/folio-rows-table';
import type { EnumOption } from '@/components/pms/enum-select';
import { ManualFolioReasonDialog } from '@/components/pms/folio/manual-folio-reason-dialog';
import { ManualLineDialogs } from '@/components/pms/folio/manual-line-dialogs';
import { PostChargeDialog } from '@/components/pms/folio/post-charge-dialog';
import { PostRoundingDialog } from '@/components/pms/folio/post-rounding-dialog';
import {
    PrintVoucherDialog,
    type VoucherOptions,
} from '@/components/pms/folio/print-voucher-dialog';
import { RecordPaymentDialog } from '@/components/pms/folio/record-payment-dialog';
import { SettleCityLedgerDialog } from '@/components/pms/folio/settle-city-ledger-dialog';
import { VoidPaymentDialog } from '@/components/pms/folio/void-payment-dialog';
import { MoveCreditDialog } from '@/components/pms/folio/move-credit-dialog';
import { RefundCreditDialog } from '@/components/pms/folio/refund-credit-dialog';
import { UndoCreditMoveDialog } from '@/components/pms/folio/undo-credit-move-dialog';
import { UndoTaxMoveDialog } from '@/components/pms/folio/undo-tax-move-dialog';
import { RefundPaymentDialog } from '@/components/pms/folio/refund-payment-dialog';
import { RemoveDiscountDialog } from '@/components/pms/folio/remove-discount-dialog';
import { RemoveRoundingDialog } from '@/components/pms/folio/remove-rounding-dialog';
import { ReverseLineDialog } from '@/components/pms/folio/reverse-line-dialog';
import { RoutingRulesSheet } from '@/components/pms/folio/routing-rules-sheet';
import { ThirdPartyFolioDialog } from '@/components/pms/folio/third-party-folio-dialog';
import { VoidInvoiceAndReopenDialog } from '@/components/pms/folio/void-invoice-and-reopen-dialog';
import { MoneyText } from '@/components/pms/money-text';
import { OnlineRefundNotices } from '@/components/pms/folio/online-refund-notices';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertAction, AlertDescription } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useCanCorrectMoney } from '@/hooks/use-is-impersonating';
import { credit as companyCredit } from '@/routes/finance/city-ledger/companies';
import { show as showArInvoice } from '@/routes/finance/city-ledger/invoices';
import { show as showEInvoice } from '@/routes/finance/e-invoices';
import { move as moveCharges } from '@/routes/reservations/folio';
import { folioRoutes } from '@/components/pms/folio/folio-owner';
import type { FolioOwner } from '@/components/pms/folio/folio-owner';
import { joinNames } from '@/lib/join-names';
import { cn } from '@/lib/utils';

function Figure({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1 rounded-lg bg-muted px-3 py-2">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

/**
 * The Folio tab: the reservation's routing actions, the folio rail (hidden for one entry) and the open folio with its
 * Balance, Projected total and rows. Everything is worked out on the server, including which actions a row offers.
 */
export function FolioTab({
    owner,
    units,
    folio,
    chargeItems,
    chargeCodes,
    folioDiscounts,
    manualReasons,
    paymentOptions,
    tripBalanceDue = null,
    canViewCompany,
    companies,
    canManageRouting,
    routingRules,
    creditInvoice,
    manualLines,
    manualFolios,
    manualTaxes,
    oldFolioUrl = null,
    voucher,
    summaryHidden,
    onToggleSummary,
    onCorrectPrice,
    currency,
}: {
    /** The reservation or event the folio belongs to. An event folio has no units, routing, moves, manual entry or e-invoice. */
    owner: FolioOwner;
    units: App.Data.Reservations.ReservationUnitOptionData[];
    folio: App.Data.Folio.FolioData | null;
    chargeItems?: App.Data.Reservations.ChargeItemOptionData[];
    chargeCodes?: App.Data.Reservations.ChargeCodeOptionData[];
    folioDiscounts?: App.Data.Folio.FolioDiscountOptionData[];
    /** The reasons the manual folio dialog offers. */
    manualReasons: EnumOption[];
    paymentOptions?: App.Data.Payments.PaymentFormOptionsData;
    /** What the whole trip still owes, for Pay for in Record payment. */
    tripBalanceDue?: string | null;
    canViewCompany: boolean;
    companies?: App.Data.CityLedger.CompanyOptionData[];
    canManageRouting: boolean;
    routingRules?: App.Data.Folio.RoutingRulesData | null;
    creditInvoice?: App.Data.CityLedger.ArInvoiceData | null;
    /** The row menu Dialogs' data by charge line id, and the folios and taxes they pick from. Only for `folio.manual`. */
    manualLines: Record<number, App.Data.Folio.ManualLineData>;
    manualFolios?: App.Data.Folio.ManualFolioOptionData[];
    manualTaxes?: App.Data.Catalogues.ChargeItemTaxData[];
    /** The old folio page, for `folio.manual` inside the migration window on a stay that began before go-live. */
    oldFolioUrl?: string | null;
    voucher: VoucherOptions;
    summaryHidden: boolean;
    onToggleSummary: () => void;
    /** Opens Change price for the night of a posted room line. The page holds the Dialog. */
    onCorrectPrice?: (row: App.Data.Folio.FolioRowData) => void;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const canCorrectMoney = useCanCorrectMoney();
    // Routing, moves, manual entry and e-invoice belong to a reservation. The server never offers them on an
    // event folio, so their pieces below never show for one.
    const reservationId = owner.kind === 'reservation' ? owner.id : 0;
    const [loadingCredit, setLoadingCredit] = useState(false);
    const [loadingVoid, setLoadingVoid] = useState(false);
    const creditFlow = useCreditNoteFlow(false, (done) =>
        router.reload({ only: ['creditInvoice'], onFinish: done }),
    );
    const startCredit = () => {
        setLoadingCredit(true);
        router.reload({
            only: ['creditInvoice'],
            onFinish: () => {
                setLoadingCredit(false);
                creditFlow.setCrediting(true);
            },
        });
    };
    const startVoid = () => {
        setLoadingVoid(true);
        router.reload({
            only: ['creditInvoice'],
            onFinish: () => {
                setLoadingVoid(false);
                creditFlow.setVoiding(true);
            },
        });
    };
    const [creatingThirdParty, setCreatingThirdParty] = useState(false);
    const [routing, setRouting] = useState(false);
    const [posting, setPosting] = useState(false);
    const [paying, setPaying] = useState(false);
    const [refunding, setRefunding] =
        useState<App.Data.Folio.FolioRowData | null>(null);
    const [voiding, setVoiding] = useState<App.Data.Folio.FolioRowData | null>(
        null,
    );
    const [refundingCredit, setRefundingCredit] = useState(false);
    const [discounting, setDiscounting] = useState(false);
    const [managing, setManaging] = useState(false);
    const [closing, setClosing] = useState(false);
    const pageUrl = usePage().url;
    // The e-invoice page's Fix and submit again link opens the form straight away.
    const [issuingEInvoice, setIssuingEInvoice] = useState(
        () =>
            (folio?.canSubmitEInvoice ?? false) &&
            new URLSearchParams(pageUrl.split('?')[1] ?? '').get(
                'e_invoice',
            ) === 'fix',
    );
    const [settling, setSettling] = useState(false);
    const [voucherOpen, setVoucherOpen] = useState(false);
    const [voucherInitial, setVoucherInitial] = useState<string[]>([]);
    const [removing, setRemoving] =
        useState<App.Data.Folio.FolioRowData | null>(null);
    const [rounding, setRounding] = useState(false);
    const [removingRounding, setRemovingRounding] =
        useState<App.Data.Folio.FolioRowData | null>(null);
    const [reversing, setReversing] =
        useState<App.Data.Folio.FolioRowData | null>(null);
    const [undoingMove, setUndoingMove] =
        useState<App.Data.Folio.FolioRowData | null>(null);
    const [movingCredit, setMovingCredit] = useState(false);
    const [undoingTaxMove, setUndoingTaxMove] =
        useState<App.Data.Folio.FolioRowData | null>(null);
    const [lineTarget, setLineTarget] =
        useState<ComponentProps<typeof ManualLineDialogs>['target']>(null);
    useFormOptions(
        lineTarget !== null,
        manualFolios !== undefined && manualTaxes !== undefined,
        ['manualFolios', 'manualTaxes'],
    );

    const summaryLabel = summaryHidden ? 'Show summary' : 'Hide summary';

    const canManageManually = folio?.canManageManually ?? false;
    const canMoveCredit = (folio?.creditMove ?? null) !== null;
    const canPostRounding = folio?.canPostRounding ?? false;
    const moreActions = (canMove: boolean) =>
        (canMove ||
            canPostRounding ||
            canMoveCredit ||
            canManageRouting ||
            canManageManually ||
            oldFolioUrl !== null) && (
            <DropdownMenu>
                <DropdownMenuTrigger render={<Button variant="outline" />}>
                    <MoreHorizontal data-icon="inline-start" />
                    More actions
                    <ChevronDown data-icon="inline-end" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="min-w-48">
                    {(canMove || canPostRounding) && (
                        <DropdownMenuGroup>
                            <DropdownMenuLabel>Charges</DropdownMenuLabel>
                            {canMove && (
                                <DropdownMenuItem
                                    render={
                                        <Link
                                            href={moveCharges.url(
                                                { reservation: reservationId },
                                                {
                                                    query: {
                                                        to: Number(folio?.key),
                                                    },
                                                },
                                            )}
                                        />
                                    }
                                >
                                    <ArrowRightLeft />
                                    Move charges
                                </DropdownMenuItem>
                            )}
                            {canPostRounding && (
                                <DropdownMenuItem
                                    onClick={() => setRounding(true)}
                                >
                                    <Diff />
                                    Post rounding…
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuGroup>
                    )}
                    {(canMove || canPostRounding) && canMoveCredit && (
                        <DropdownMenuSeparator />
                    )}
                    {canMoveCredit && (
                        <DropdownMenuGroup>
                            <DropdownMenuLabel>Payments</DropdownMenuLabel>
                            <DropdownMenuItem
                                onClick={() => setMovingCredit(true)}
                            >
                                <ArrowLeftRight />
                                Move credit…
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    )}
                    {(canMove || canPostRounding || canMoveCredit) &&
                        canManageRouting && <DropdownMenuSeparator />}
                    {canManageRouting && (
                        <DropdownMenuGroup>
                            <DropdownMenuLabel>Routing</DropdownMenuLabel>
                            <DropdownMenuItem onClick={() => setRouting(true)}>
                                <Split />
                                Routing rules
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onClick={() => setCreatingThirdParty(true)}
                            >
                                <UserPlus />
                                Third-party folio
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    )}
                    {(canMove ||
                        canPostRounding ||
                        canMoveCredit ||
                        canManageRouting) &&
                        (canManageManually || oldFolioUrl !== null) && (
                            <DropdownMenuSeparator />
                        )}
                    {(canManageManually || oldFolioUrl !== null) && (
                        <DropdownMenuGroup>
                            <DropdownMenuLabel>Manual</DropdownMenuLabel>
                            {canManageManually && (
                                <DropdownMenuItem
                                    onClick={() => setManaging(true)}
                                >
                                    <PencilLine />
                                    Manual Folio Editor…
                                </DropdownMenuItem>
                            )}
                            {oldFolioUrl !== null && (
                                <DropdownMenuItem
                                    render={<Link href={oldFolioUrl} />}
                                >
                                    <History />
                                    Copy old folio
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuGroup>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        );

    const routingOverlays = canManageRouting && (
        <>
            <ThirdPartyFolioDialog
                open={creatingThirdParty}
                onOpenChange={setCreatingThirdParty}
                reservationId={reservationId}
                canViewCompany={canViewCompany}
                companies={companies}
            />
            <RoutingRulesSheet
                open={routing}
                onOpenChange={setRouting}
                reservationId={reservationId}
                units={units}
                routing={routingRules}
                chargeCodes={chargeCodes}
            />
        </>
    );

    if (folio === null) {
        return (
            <div className="flex flex-col gap-4">
                <div className="flex flex-wrap gap-2">{moreActions(false)}</div>
                {routingOverlays}
                <EmptyState
                    icon={CreditCard}
                    title="No folio yet"
                    description="Charges appear here once a unit has nights or an add-on."
                />
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            {routingOverlays}
            {canCorrectMoney &&
                folio.canVoidAndReopen &&
                folio.arInvoiceNumber && (
                    <VoidInvoiceAndReopenDialog
                        owner={owner}
                        folioId={Number(folio.key)}
                        invoiceNumber={folio.arInvoiceNumber}
                        invoice={creditInvoice}
                        currency={currency}
                        open={creditFlow.voiding}
                        onOpenChange={creditFlow.setVoiding}
                        onReverse={creditFlow.reverseFromVoid}
                    />
                )}
            {canCorrectMoney && folio.canCreditArInvoice && creditInvoice && (
                <IssueCreditNoteDialog
                    open={creditFlow.crediting}
                    onOpenChange={creditFlow.setCrediting}
                    invoice={creditInvoice}
                    currency={currency}
                    onReverse={creditFlow.reverseFromCredit}
                />
            )}
            {canCorrectMoney &&
                (folio.canCreditArInvoice || folio.canVoidAndReopen) && (
                    <ReverseAllocationDialog
                        allocation={creditFlow.reversing}
                        onClose={creditFlow.closeReverse}
                        currency={currency}
                    />
                )}
            <div className="flex flex-col gap-4">
                <div className="flex flex-col gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-2 ps-3 pt-2">
                        <div className="flex flex-col gap-1">
                            <div className="flex items-center gap-2">
                                <h2 className="font-heading text-base font-medium">
                                    {folio.name}
                                </h2>
                                {folio.status && (
                                    <StatusBadge status={folio.status} />
                                )}
                                {folio.eInvoiceSubmissionId && (
                                    <Link
                                        href={showEInvoice.url({
                                            submission:
                                                folio.eInvoiceSubmissionId,
                                        })}
                                        className="inline-flex items-center gap-1 transition-opacity hover:opacity-80"
                                        title="Open the e-invoice"
                                    >
                                        <StatusBadge
                                            status={{
                                                value:
                                                    folio.eInvoiceStatus ??
                                                    'submitted',
                                                label: `E-Invoice: ${folio.eInvoiceStatusLabel ?? 'Submitted'}`,
                                                tone:
                                                    (folio.eInvoiceStatusTone as App.Enums.Tone) ??
                                                    'info',
                                            }}
                                        />
                                    </Link>
                                )}
                            </div>
                            {folio.number && (
                                <p className="text-sm text-muted-foreground">
                                    Folio {folio.number}
                                    {folio.invoiceNumber &&
                                        ` · Invoice ${folio.invoiceNumber}${folio.invoiceVoided ? ' (void)' : ''}`}
                                </p>
                            )}
                        </div>
                        <div className="flex items-center gap-2">
                            {(folio.canPrintVoucher ||
                                folio.canPrintInvoice) && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger
                                        render={<Button variant="outline" />}
                                    >
                                        <Printer data-icon="inline-start" />
                                        Print
                                        <ChevronDown data-icon="inline-end" />
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        {folio.canPrintVoucher && (
                                            <DropdownMenuItem
                                                onClick={() => {
                                                    setVoucherInitial([]);
                                                    setVoucherOpen(true);
                                                }}
                                            >
                                                <Ticket />
                                                Print voucher
                                            </DropdownMenuItem>
                                        )}
                                        {folio.canPrintInvoice && (
                                            <DropdownMenuItem
                                                render={
                                                    <a
                                                        href={
                                                            folioRoutes(
                                                                owner,
                                                            ).invoice(
                                                                Number(
                                                                    folio.key,
                                                                ),
                                                            ).url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    />
                                                }
                                            >
                                                <FileText />
                                                Print invoice
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                            {folio.canSubmitEInvoice && (
                                <Button
                                    variant="outline"
                                    onClick={() => setIssuingEInvoice(true)}
                                >
                                    <FileCheck data-icon="inline-start" />
                                    {folio.eInvoiceStatus === 'invalid'
                                        ? 'Fix and send again'
                                        : 'Issue e-invoice'}
                                </Button>
                            )}
                            {folio.canClose && (
                                <Button
                                    variant="outline"
                                    onClick={() => setClosing(true)}
                                >
                                    <Lock data-icon="inline-start" />
                                    Close folio
                                </Button>
                            )}
                            <Tooltip>
                                <TooltipTrigger
                                    render={
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            aria-label={summaryLabel}
                                            aria-pressed={summaryHidden}
                                            className={cn(
                                                owner.kind === 'reservation' &&
                                                    'max-lg:hidden',
                                            )}
                                            onClick={onToggleSummary}
                                        />
                                    }
                                >
                                    {summaryHidden ? (
                                        <PanelRightOpen />
                                    ) : (
                                        <PanelRightClose />
                                    )}
                                </TooltipTrigger>
                                <TooltipContent>{summaryLabel}</TooltipContent>
                            </Tooltip>
                        </div>
                    </div>
                    <dl className="grid gap-2 sm:grid-cols-3">
                        <Figure label="Balance">
                            {folio.balance === null ? (
                                <span className="text-muted-foreground">
                                    Not started
                                </span>
                            ) : (
                                <span
                                    className={cn(
                                        Number(folio.balance) > 0 &&
                                            'text-destructive',
                                    )}
                                >
                                    <MoneyText
                                        amount={folio.balance}
                                        currency={currency}
                                    />
                                </span>
                            )}
                        </Figure>
                        <Figure label="Projected total">
                            <MoneyText
                                amount={folio.projectedTotal}
                                currency={currency}
                            />
                        </Figure>
                        <Figure label="Posted lines">
                            <span className="tabular-nums">
                                {folio.lineCount}
                            </span>
                        </Figure>
                    </dl>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-2">
                            {moreActions(folio.canMoveCharges)}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {folio.canApplyDiscount && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDiscounting(true)}
                                >
                                    <BadgePercent data-icon="inline-start" />
                                    Apply discount
                                </Button>
                            )}
                            {folio.canRecordPayment && (
                                <Button
                                    variant={
                                        folio.canPostCharge
                                            ? 'outline'
                                            : 'default'
                                    }
                                    onClick={() => setPaying(true)}
                                >
                                    <Banknote data-icon="inline-start" />
                                    Record payment
                                </Button>
                            )}
                            {folio.refundCredit !== null && canCorrectMoney && (
                                <Button
                                    variant="outline"
                                    onClick={() => setRefundingCredit(true)}
                                >
                                    <RotateCcw data-icon="inline-start" />
                                    Refund credit
                                </Button>
                            )}
                            {folio.canSettleToCityLedger && (
                                <Button
                                    variant="outline"
                                    onClick={() => setSettling(true)}
                                >
                                    <Landmark data-icon="inline-start" />
                                    Settle to City ledger
                                </Button>
                            )}
                            {folio.canPostCharge && (
                                <Button onClick={() => setPosting(true)}>
                                    <Plus data-icon="inline-start" />
                                    Post charge
                                </Button>
                            )}
                        </div>
                    </div>
                    <OnlineRefundNotices
                        reservationId={reservationId}
                        folio={folio}
                        currency={currency}
                        canRetry={canCorrectMoney}
                    />
                    {folio.eInvoiceRequired && (
                        <Alert variant="destructive">
                            <Info />
                            <AlertDescription>
                                This stay is over RM10,000, so LHDN needs its
                                own e-invoice. The monthly summary cannot take
                                it. Press <strong>Issue e-invoice</strong> and
                                use the guest's own tax number.
                            </AlertDescription>
                        </Alert>
                    )}
                    {folio.collectedTaxNote && (
                        <CollectedTaxNote
                            note={folio.collectedTaxNote}
                            reservationId={reservationId}
                        />
                    )}
                    {folio.closedNotice && (
                        <Alert className="flex flex-wrap items-center gap-x-2 gap-y-2 has-data-[slot=alert-action]:pr-2.5 *:[svg]:translate-y-0">
                            <Info />
                            <AlertDescription className="min-w-0 flex-1 basis-60">
                                {folio.closedNotice}
                            </AlertDescription>
                            {(folio.canPrintInvoice ||
                                folio.canReopen ||
                                folio.canOpenArInvoice ||
                                folio.canCreditArInvoice ||
                                folio.canVoidAndReopen ||
                                folio.canSubmitEInvoice ||
                                folio.eInvoiceSubmissionId !== null) && (
                                <AlertAction className="static flex flex-wrap items-center gap-2">
                                    {folio.canSubmitEInvoice && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setIssuingEInvoice(true)
                                            }
                                        >
                                            <FileCheck data-icon="inline-start" />
                                            {folio.eInvoiceStatus === 'invalid'
                                                ? 'Fix and send again'
                                                : 'Issue e-invoice'}
                                        </Button>
                                    )}
                                    {folio.eInvoiceSubmissionId !== null && (
                                        <Link
                                            href={showEInvoice.url({
                                                submission:
                                                    folio.eInvoiceSubmissionId,
                                            })}
                                            className={buttonVariants({
                                                variant: 'outline',
                                                size: 'sm',
                                            })}
                                        >
                                            <FileCheck data-icon="inline-start" />
                                            View e-invoice
                                        </Link>
                                    )}
                                    {folio.arInvoiceId !== null ? (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger
                                                render={
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                    />
                                                }
                                            >
                                                <FileText data-icon="inline-start" />
                                                Invoice
                                                <ChevronDown data-icon="inline-end" />
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="end"
                                                className="min-w-56"
                                            >
                                                {folio.canPrintInvoice && (
                                                    <DropdownMenuItem
                                                        render={
                                                            <a
                                                                href={
                                                                    folioRoutes(
                                                                        owner,
                                                                    ).invoice(
                                                                        Number(
                                                                            folio.key,
                                                                        ),
                                                                    ).url
                                                                }
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            />
                                                        }
                                                    >
                                                        <Printer />
                                                        Print invoice
                                                    </DropdownMenuItem>
                                                )}
                                                {folio.canOpenArInvoice && (
                                                    <DropdownMenuItem
                                                        render={
                                                            <Link
                                                                href={showArInvoice.url(
                                                                    {
                                                                        invoice:
                                                                            folio.arInvoiceId,
                                                                    },
                                                                )}
                                                            />
                                                        }
                                                    >
                                                        <ExternalLink />
                                                        Open invoice
                                                    </DropdownMenuItem>
                                                )}
                                                {folio.canCreditArInvoice &&
                                                    canCorrectMoney && (
                                                        <DropdownMenuItem
                                                            disabled={
                                                                loadingCredit
                                                            }
                                                            onClick={
                                                                startCredit
                                                            }
                                                        >
                                                            {loadingCredit ? (
                                                                <Spinner />
                                                            ) : (
                                                                <ReceiptText />
                                                            )}
                                                            Issue credit note
                                                        </DropdownMenuItem>
                                                    )}
                                                {folio.canVoidAndReopen &&
                                                    canCorrectMoney && (
                                                        <>
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem
                                                                disabled={
                                                                    loadingVoid
                                                                }
                                                                onClick={
                                                                    startVoid
                                                                }
                                                            >
                                                                {loadingVoid ? (
                                                                    <Spinner />
                                                                ) : (
                                                                    <LockOpen />
                                                                )}
                                                                <span className="flex flex-col">
                                                                    Void invoice
                                                                    and reopen
                                                                    {folio.voidInvoiceBlockedBy && (
                                                                        <span className="text-xs text-muted-foreground">
                                                                            {
                                                                                folio.voidInvoiceBlockedBy
                                                                            }
                                                                        </span>
                                                                    )}
                                                                </span>
                                                            </DropdownMenuItem>
                                                        </>
                                                    )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    ) : (
                                        <>
                                            {folio.canPrintInvoice && (
                                                <a
                                                    href={
                                                        folioRoutes(
                                                            owner,
                                                        ).invoice(
                                                            Number(folio.key),
                                                        ).url
                                                    }
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className={buttonVariants({
                                                        variant: 'outline',
                                                        size: 'sm',
                                                    })}
                                                >
                                                    <Printer data-icon="inline-start" />
                                                    Print invoice
                                                </a>
                                            )}
                                        </>
                                    )}
                                    {folio.canReopen && (
                                        <Form
                                            {...folioRoutes(owner).reopen(
                                                Number(folio.key),
                                            ).form}
                                            options={{
                                                preserveScroll: true,
                                                except: KEEP_OPTIONS,
                                            }}
                                        >
                                            {({ processing }) => (
                                                <Button
                                                    type="submit"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={processing}
                                                    focusableWhenDisabled
                                                >
                                                    {processing ? (
                                                        <Spinner data-icon="inline-start" />
                                                    ) : (
                                                        <LockOpen data-icon="inline-start" />
                                                    )}
                                                    Reopen folio
                                                </Button>
                                            )}
                                        </Form>
                                    )}
                                </AlertAction>
                            )}
                        </Alert>
                    )}
                    {folio.rows.length === 0 ? (
                        <EmptyState
                            icon={CreditCard}
                            title="Nothing on this folio"
                            description="Posted and scheduled charges appear here."
                        />
                    ) : (
                        <FolioRowsTable
                            owner={owner}
                            folioId={Number(folio.key)}
                            rows={folio.rows}
                            currency={currency}
                            oldSystem={{
                                title: folio.oldSystemTitle,
                                total: folio.oldSystemTotal,
                                editUrl: canManageManually ? oldFolioUrl : null,
                            }}
                            onPrintVoucher={(row) => {
                                const at = folio.rows.indexOf(row);
                                const children: string[] = [];

                                if (row.level === 0) {
                                    for (
                                        let next = at + 1;
                                        folio.rows[next]?.level > 0 &&
                                        folio.rows[next].state === row.state;
                                        next++
                                    ) {
                                        if (folio.rows[next].printable) {
                                            children.push(folio.rows[next].key);
                                        }
                                    }
                                }

                                setVoucherInitial([row.key, ...children]);
                                setVoucherOpen(true);
                            }}
                            onAction={(row, action) => {
                                if (action === 'reverse') {
                                    setReversing(row);
                                } else if (action === 'move') {
                                    router.visit(
                                        moveCharges.url(
                                            { reservation: reservationId },
                                            { query: { line: row.lineId } },
                                        ),
                                    );
                                } else if (action === 'correct_price') {
                                    onCorrectPrice?.(row);
                                } else if (action === 'refund') {
                                    setRefunding(row);
                                } else if (action === 'void') {
                                    setVoiding(row);
                                } else if (action === 'remove_discount') {
                                    setRemoving(row);
                                } else if (action === 'remove_rounding') {
                                    setRemovingRounding(row);
                                } else if (action === 'undo_credit_move') {
                                    setUndoingMove(row);
                                } else if (action === 'undo_tax_move') {
                                    setUndoingTaxMove(row);
                                } else if (row.lineId !== null) {
                                    const line = manualLines[row.lineId];

                                    if (line !== undefined) {
                                        setLineTarget({ row, line, action });
                                    }
                                }
                            }}
                        />
                    )}
                </div>
                {folio.canManageManually && (
                    <ManualFolioReasonDialog
                        open={managing}
                        onOpenChange={setManaging}
                        options={manualReasons}
                        reservationId={reservationId}
                        folioId={Number(folio.key)}
                    />
                )}
                {folio.canPostCharge && (
                    <PostChargeDialog
                        open={posting}
                        onOpenChange={setPosting}
                        owner={owner}
                        folio={folio}
                        chargeItems={chargeItems}
                        currency={currency}
                    />
                )}
                {folio.canRecordPayment && (
                    <RecordPaymentDialog
                        open={paying}
                        onOpenChange={setPaying}
                        owner={owner}
                        folio={folio}
                        options={paymentOptions}
                        tripBalanceDue={tripBalanceDue}
                        currency={currency}
                    />
                )}
                <RefundPaymentDialog
                    owner={owner}
                    folioId={Number(folio.key)}
                    row={refunding}
                    currency={currency}
                    canOtherMethod={folio.canRefundOtherMethod}
                    options={paymentOptions}
                    onClose={() => setRefunding(null)}
                />
                <VoidPaymentDialog
                    owner={owner}
                    folioId={Number(folio.key)}
                    row={voiding}
                    currency={currency}
                    onClose={() => setVoiding(null)}
                />
                {folio.refundCredit !== null && (
                    <RefundCreditDialog
                        open={refundingCredit}
                        onOpenChange={setRefundingCredit}
                        owner={owner}
                        folio={folio}
                        currency={currency}
                        options={paymentOptions}
                    />
                )}
                {folio.canPrintVoucher && (
                    <PrintVoucherDialog
                        key={voucherInitial.join(',')}
                        open={voucherOpen}
                        onOpenChange={setVoucherOpen}
                        owner={owner}
                        folioId={
                            folio.kind === 'not_started'
                                ? null
                                : Number(folio.key)
                        }
                        unitId={folio.paymentUnitId}
                        rows={folio.rows.filter((row) => row.printable)}
                        options={voucher}
                        initial={voucherInitial}
                        currency={currency}
                    />
                )}
                {folio.canSettleToCityLedger && (
                    <SettleCityLedgerDialog
                        open={settling}
                        onOpenChange={setSettling}
                        owner={owner}
                        folio={folio}
                        currency={currency}
                    />
                )}
                {folio.canClose && (
                    <CloseFolioDialog
                        open={closing}
                        onOpenChange={setClosing}
                        owner={owner}
                        folio={folio}
                    />
                )}
                {folio.canSubmitEInvoice && (
                    <IssueFolioEInvoiceDialog
                        open={issuingEInvoice}
                        onOpenChange={setIssuingEInvoice}
                        reservationId={reservationId}
                        folio={folio}
                    />
                )}
                {folio.canApplyDiscount && (
                    <ApplyDiscountDialog
                        open={discounting}
                        onOpenChange={setDiscounting}
                        owner={owner}
                        folioId={Number(folio.key)}
                        discounts={folioDiscounts}
                        currency={currency}
                    />
                )}
                <RemoveDiscountDialog
                    owner={owner}
                    folioId={Number(folio.key)}
                    row={removing}
                    onClose={() => setRemoving(null)}
                />
                {folio.canPostRounding && (
                    <PostRoundingDialog
                        open={rounding}
                        onOpenChange={setRounding}
                        reservationId={reservationId}
                        folio={folio}
                        currency={currency}
                    />
                )}
                <RemoveRoundingDialog
                    reservationId={reservationId}
                    folioId={Number(folio.key)}
                    row={removingRounding}
                    currency={currency}
                    onClose={() => setRemovingRounding(null)}
                />
                {folio.canManageManually && (
                    <ManualLineDialogs
                        context={{
                            reservationId,
                            folioId: Number(folio.key),
                            currency,
                            folios: manualFolios ?? [],
                            taxes: manualTaxes ?? [],
                        }}
                        reason=""
                        target={lineTarget}
                        onClose={() => setLineTarget(null)}
                    />
                )}
                <ReverseLineDialog
                    owner={owner}
                    folioId={Number(folio.key)}
                    row={reversing}
                    onClose={() => setReversing(null)}
                />
                <UndoCreditMoveDialog
                    reservationId={reservationId}
                    folioId={Number(folio.key)}
                    row={undoingMove}
                    currency={currency}
                    onClose={() => setUndoingMove(null)}
                />
                <UndoTaxMoveDialog
                    reservationId={reservationId}
                    folioId={Number(folio.key)}
                    row={undoingTaxMove}
                    rows={folio.rows}
                    currency={currency}
                    onClose={() => setUndoingTaxMove(null)}
                />
                {folio.creditMove !== null && (
                    <MoveCreditDialog
                        open={movingCredit}
                        onOpenChange={setMovingCredit}
                        reservationId={reservationId}
                        folio={folio}
                        move={folio.creditMove}
                        currency={currency}
                    />
                )}
            </div>
        </div>
    );
}

/**
 * Why taxes on a unit folio sit apart from their room charge: the company pays the room, not these taxes. A user who
 * may change the company gets a link to the switch that makes it pay them too.
 */
function CollectedTaxNote({
    note,
    reservationId,
}: {
    note: App.Data.Folio.CollectedTaxNoteData;
    reservationId: number;
}) {
    const them = note.taxes.length === 1 ? 'it' : 'them';

    return (
        <Alert>
            <Info />
            <AlertDescription>
                <p>
                    {note.payer} pays the room, not {joinNames(note.taxes)}. The
                    guest pays {them} on this folio.
                </p>
                {note.companyId !== null && (
                    <p>
                        To have {note.payer} pay {them}, turn on{' '}
                        <Link
                            href={companyCredit.url({
                                company: note.companyId,
                            })}
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            Company pays taxes collected at check-in
                        </Link>
                        .
                    </p>
                )}
                {note.moveToFolioId !== null && note.moveLineIds.length > 0 && (
                    <p>
                        If {note.payer} pays the ones already charged,{' '}
                        <Link
                            href={moveCharges.url(
                                { reservation: reservationId },
                                {
                                    query: {
                                        to: note.moveToFolioId,
                                        lines: note.moveLineIds,
                                    },
                                },
                            )}
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            move{' '}
                            {note.moveLineIds.length === 1
                                ? 'it'
                                : `all ${note.moveLineIds.length}`}{' '}
                            to {note.moveTo}
                        </Link>
                        .
                    </p>
                )}
            </AlertDescription>
        </Alert>
    );
}
