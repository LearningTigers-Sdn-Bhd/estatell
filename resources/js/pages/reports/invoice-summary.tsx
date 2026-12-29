import { FileText } from 'lucide-react';
import { DateText } from '@/components/pms/date-text';
import type { EnumOption } from '@/components/pms/enum-select';
import { MoneyText } from '@/components/pms/money-text';
import { ReportScreen } from '@/components/pms/reports/report-screen';
import type {
    ReportCells,
    ReportTotalCells,
} from '@/components/pms/reports/report-screen';
import { invoiceSummary } from '@/routes/reports';

type Row = App.Data.Reports.InvoiceSummaryRow;
type Layout = App.Data.Reports.ReportLayoutData;

type Props = {
    rows: Illuminate.LengthAwarePaginator<number, Row>;
    totals: App.Data.Reports.ReportTotals;
    sort: string;
    layout: Layout;
    canEditLayout: boolean;
    orientationOptions: EnumOption[];
    from: string;
    to: string;
    maxRangeDays: number | null;
    search: string;
    currency: App.Data.Property.CurrencyData | null;
};

const money =
    (amount: (row: Row) => string): ReportCells<Row>[string] =>
    (row, currency) => (
        <MoneyText amount={amount(row)} currency={currency} plain />
    );

const totalMoney: ReportTotalCells[string] = (figure, currency) => (
    <MoneyText amount={String(figure)} currency={currency} plain />
);

const cells: ReportCells<Row> = {
    invoice: (row) => <span className="font-medium">{row.invoice}</span>,
    date: (row) => <DateText date={row.date} />,
    charges: money((row) => row.charges),
    tax: money((row) => row.tax),
    total: money((row) => row.total),
    paid: money((row) => row.paid),
    city_ledger: money((row) => row.cityLedger),
    balance: money((row) => row.balance),
};

const totalCells: ReportTotalCells = {
    charges: totalMoney,
    tax: totalMoney,
    total: totalMoney,
    paid: totalMoney,
    city_ledger: totalMoney,
    balance: totalMoney,
};

export default function InvoiceSummaryReport(props: Props) {
    return (
        <ReportScreen
            {...props}
            report="invoice-summary"
            searchPlaceholder="Invoice, folio or booking no., or bill to"
            title="Invoice summary"
            description="Every invoice issued in the dates you pick, with its tax, payments and balance as it is now."
            emptyIcon={FileText}
            emptyTitle="No invoices issued in these dates"
            emptyDescription="An invoice is issued when a folio or a trip invoice is closed. Pick other dates to see invoices."
            cells={cells}
            totalCells={totalCells}
        />
    );
}

InvoiceSummaryReport.layout = {
    breadcrumbs: [{ title: 'Invoice summary', href: invoiceSummary() }],
};
