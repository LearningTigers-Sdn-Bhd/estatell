import { CreditCard } from 'lucide-react';
import { DateText } from '@/components/pms/date-text';
import type { EnumOption } from '@/components/pms/enum-select';
import { MoneyText } from '@/components/pms/money-text';
import { ReportScreen } from '@/components/pms/reports/report-screen';
import type {
    ReportCells,
    ReportTotalCells,
} from '@/components/pms/reports/report-screen';
import { StatusBadge } from '@/components/pms/status-badge';
import { payments } from '@/routes/reports';

type Row = App.Data.Reports.PaymentRow;
type Layout = App.Data.Reports.ReportLayoutData;

type Props = {
    rows: Illuminate.LengthAwarePaginator<number, Row>;
    totals: App.Data.Reports.ReportTotals;
    breakdown: App.Data.Reports.ReportBreakdown;
    sort: string;
    layout: Layout;
    canEditLayout: boolean;
    orientationOptions: EnumOption[];
    from: string;
    to: string;
    maxRangeDays: number | null;
    group: App.Enums.ReportGroup;
    groupOptions: EnumOption[];
    staff: string;
    staffOptions: EnumOption[];
    refundsOnly: boolean;
    dateBasis: App.Enums.PaymentDateBasis;
    dateBasisOptions: EnumOption[];
    search: string;
    currency: App.Data.Property.CurrencyData | null;
};

const cells: ReportCells<Row> = {
    date: (row) => <DateText date={row.date} />,
    received_on: (row) => <DateText date={row.received_on} />,
    remarks: (row) =>
        row.reference || row.refund_reason || row.notes ? (
            <>
                {row.reference}
                {[row.refund_reason, row.notes].map(
                    (text, index) =>
                        text && (
                            <span
                                key={index}
                                className="block text-xs text-muted-foreground"
                            >
                                {text}
                            </span>
                        ),
                )}
            </>
        ) : null,
    payer: (row) => <span className="font-medium">{row.payer}</span>,
    status: (row) => <StatusBadge status={row.status} />,
    amount: (row, currency) => (
        <MoneyText amount={row.amount} currency={currency} plain />
    ),
};

const totalCells: ReportTotalCells = {
    amount: (figure, currency) => (
        <MoneyText amount={String(figure)} currency={currency} plain />
    ),
};

export default function PaymentsReport(props: Props) {
    return (
        <ReportScreen
            {...props}
            report="payments"
            searchPlaceholder="Receipt, invoice, folio or booking no."
            title="Payments"
            description="Payments and refunds by posting date, or by the day the money came in, with city ledger payments. Only completed payments count in the totals; refunds are negative. Group by method or by staff for a cash-up."
            emptyIcon={CreditCard}
            emptyTitle="No payments in these dates"
            emptyDescription="Pick another range to see payments."
            cells={cells}
            totalCells={totalCells}
        />
    );
}

PaymentsReport.layout = {
    breadcrumbs: [{ title: 'Payments', href: payments() }],
};
