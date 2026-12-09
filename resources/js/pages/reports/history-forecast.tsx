import { ChartGantt } from 'lucide-react';
import { DateText } from '@/components/pms/date-text';
import type { EnumOption } from '@/components/pms/enum-select';
import { MoneyText } from '@/components/pms/money-text';
import { ReportScreen } from '@/components/pms/reports/report-screen';
import { RoomStatsChart } from '@/components/pms/reports/room-stats-chart';
import type {
    ReportCells,
    ReportTotalCells,
} from '@/components/pms/reports/report-screen';
import { StatusBadge } from '@/components/pms/status-badge';
import { historyForecast } from '@/routes/reports';

type Row = App.Data.Reports.HistoryForecastRow;
type Layout = App.Data.Reports.ReportLayoutData;
type MoneyKey =
    | 'adr'
    | 'revpar'
    | 'room_charges'
    | 'food_revenue'
    | 'other_revenue'
    | 'extra_charges'
    | 'tax';

type Props = {
    rows: Illuminate.LengthAwarePaginator<number, Row>;
    totals: App.Data.Reports.ReportTotals;
    sections: App.Data.Reports.ReportSection[];
    chart: App.Data.Reports.RoomStatsChartData;
    sort: string;
    layout: Layout;
    canEditLayout: boolean;
    orientationOptions: EnumOption[];
    from: string;
    to: string;
    maxRangeDays: number | null;
    presets: App.Enums.ReportDatePreset[] | null;
    currency: App.Data.Property.CurrencyData | null;
};

const percent = (value: string) => (
    <span className="tabular-nums">{Number(value).toFixed(2)}%</span>
);

/** Private or dorm occupancy; null when the date has none on sale. */
const percentOrDash = (value: string | null) =>
    value === null ? (
        <span className="text-muted-foreground">—</span>
    ) : (
        percent(value)
    );

const money =
    (key: MoneyKey) =>
    (row: Row, currency: App.Data.Property.CurrencyData | null) => (
        <MoneyText amount={row[key]} currency={currency} plain />
    );

const moneyTotal = (
    figure: string | number,
    currency: App.Data.Property.CurrencyData | null,
) => <MoneyText amount={String(figure)} currency={currency} plain />;

const cells: ReportCells<Row> = {
    date: (row) => <DateText date={row.date} />,
    basis: (row) => <StatusBadge status={row.basis} />,
    private_occupancy: (row) => percentOrDash(row.private_occupancy),
    dorm_occupancy: (row) => percentOrDash(row.dorm_occupancy),
    occupancy: (row) => percent(row.occupancy),
    adr: money('adr'),
    revpar: money('revpar'),
    room_charges: money('room_charges'),
    food_revenue: money('food_revenue'),
    other_revenue: money('other_revenue'),
    extra_charges: money('extra_charges'),
    tax: money('tax'),
    receipts: (row, currency) =>
        row.receipts === null ? (
            <span className="text-muted-foreground">—</span>
        ) : (
            <MoneyText amount={row.receipts} currency={currency} plain />
        ),
};

const totalCells: ReportTotalCells = {
    private_occupancy: (figure) => percent(String(figure)),
    dorm_occupancy: (figure) => percent(String(figure)),
    occupancy: (figure) => percent(String(figure)),
    adr: moneyTotal,
    revpar: moneyTotal,
    room_charges: moneyTotal,
    food_revenue: moneyTotal,
    other_revenue: moneyTotal,
    extra_charges: moneyTotal,
    tax: moneyTotal,
    receipts: moneyTotal,
};

export default function HistoryForecastReport(props: Props) {
    return (
        <ReportScreen
            {...props}
            chart={
                <RoomStatsChart
                    chart={props.chart}
                    currency={props.currency}
                    revenueLabel="Room revenue"
                />
            }
            report="history-forecast"
            title="History & forecast"
            description="Rooms, pax and revenue for each date. Closed dates come from the night audit and the ledger; today and later dates from the bookings on hand, at today's prices and taxes."
            emptyIcon={ChartGantt}
            emptyTitle="No figures for these dates"
            emptyDescription="Closed dates start on the first night audit. Pick another range."
            cells={cells}
            totalCells={totalCells}
        />
    );
}

HistoryForecastReport.layout = {
    breadcrumbs: [{ title: 'History & forecast', href: historyForecast() }],
};
