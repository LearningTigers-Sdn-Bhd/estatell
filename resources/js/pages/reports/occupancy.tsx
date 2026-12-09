import { Percent } from 'lucide-react';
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
import { occupancy } from '@/routes/reports';

type Row = App.Data.Reports.OccupancyRow;
type Layout = App.Data.Reports.ReportLayoutData;

type Props = {
    rows: Illuminate.LengthAwarePaginator<number, Row>;
    totals: App.Data.Reports.ReportTotals;
    chart: App.Data.Reports.RoomStatsChartData;
    sort: string;
    layout: Layout;
    canEditLayout: boolean;
    orientationOptions: EnumOption[];
    from: string;
    to: string;
    maxRangeDays: number | null;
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

const cells: ReportCells<Row> = {
    date: (row) => (
        <span className="flex items-center gap-2">
            <DateText date={row.date} />
            {row.live && (
                <StatusBadge
                    status={{ value: 'live', label: 'Live', tone: 'info' }}
                />
            )}
        </span>
    ),
    private_occupancy: (row) => percentOrDash(row.private_occupancy),
    dorm_occupancy: (row) => percentOrDash(row.dorm_occupancy),
    occupancy: (row) => percent(row.occupancy),
    adr: (row, currency) => (
        <MoneyText amount={row.adr} currency={currency} plain />
    ),
    revpar: (row, currency) => (
        <MoneyText amount={row.revpar} currency={currency} plain />
    ),
    revenue: (row, currency) => (
        <MoneyText amount={row.revenue} currency={currency} plain />
    ),
    day_use_revenue: (row, currency) => (
        <MoneyText amount={row.day_use_revenue} currency={currency} plain />
    ),
};

const totalCells: ReportTotalCells = {
    private_occupancy: (figure) => percent(String(figure)),
    dorm_occupancy: (figure) => percent(String(figure)),
    occupancy: (figure) => percent(String(figure)),
    adr: (figure, currency) => (
        <MoneyText amount={String(figure)} currency={currency} plain />
    ),
    revpar: (figure, currency) => (
        <MoneyText amount={String(figure)} currency={currency} plain />
    ),
    revenue: (figure, currency) => (
        <MoneyText amount={String(figure)} currency={currency} plain />
    ),
    day_use_revenue: (figure, currency) => (
        <MoneyText amount={String(figure)} currency={currency} plain />
    ),
};

export default function OccupancyReport(props: Props) {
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
            report="occupancy"
            title="Occupancy"
            description="Rooms, guests and occupancy for each business date. Closed dates come from the night audit; the open date is live."
            emptyIcon={Percent}
            emptyTitle="No figures for these dates"
            emptyDescription="Figures start on the first closed business date. Pick another range."
            cells={cells}
            totalCells={totalCells}
        />
    );
}

OccupancyReport.layout = {
    breadcrumbs: [{ title: 'Occupancy', href: occupancy() }],
};
