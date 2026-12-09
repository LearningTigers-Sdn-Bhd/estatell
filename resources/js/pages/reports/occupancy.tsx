import { Head } from '@inertiajs/react';
import { BedDouble, CalendarDays, Percent } from 'lucide-react';
import { DateText } from '@/components/pms/date-text';
import type { EnumOption } from '@/components/pms/enum-select';
import { MoneyText } from '@/components/pms/money-text';
import { PageHeader } from '@/components/pms/page-header';
import { ReportScreen } from '@/components/pms/reports/report-screen';
import { RoomStatsChart } from '@/components/pms/reports/room-stats-chart';
import type {
    ReportCells,
    ReportTotalCells,
} from '@/components/pms/reports/report-screen';
import { StatusBadge } from '@/components/pms/status-badge';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { occupancy } from '@/routes/reports';

type Row = App.Data.Reports.OccupancyRow;
type RoomTypeRow = App.Data.Reports.OccupancyRoomTypeRow;
type Layout = App.Data.Reports.ReportLayoutData;

type Tab = {
    value: string;
    label: string;
    href: string;
};

type SharedProps = {
    totals: App.Data.Reports.ReportTotals;
    sort: string;
    layout: Layout;
    canEditLayout: boolean;
    orientationOptions: EnumOption[];
    from: string;
    to: string;
    maxRangeDays: number | null;
    currency: App.Data.Property.CurrencyData | null;
    note: string | null;
    sections: App.Data.Reports.ReportSection[] | null;
    group: App.Enums.ReportGroup | null;
    groupOptions: EnumOption[];
};

type DailyProps = SharedProps & {
    tab: 'daily';
    rows: Illuminate.LengthAwarePaginator<number, Row>;
    chart: App.Data.Reports.RoomStatsChartData;
};

type RoomTypeProps = SharedProps & {
    tab: 'by-room-type';
    rows: Illuminate.LengthAwarePaginator<number | string, RoomTypeRow>;
    chart: null;
};

type Props = (DailyProps | RoomTypeProps) & { tabs: Tab[] };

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

const roomTypeCells: ReportCells<RoomTypeRow> = {
    occupancy: (row) => percentOrDash(row.occupancy),
};

/** The report tabs, for the tab bar and the breadcrumbs. */
function occupancyTabs(tabs: Tab[]): TabLink[] {
    return tabs.map((item) => ({
        ...item,
        icon: item.value === 'by-room-type' ? BedDouble : CalendarDays,
    }));
}

function DailyScreen({ tab, chart, ...props }: DailyProps) {
    return (
        <ReportScreen
            {...props}
            embedded
            query={{ tab }}
            layoutLabel="Occupancy › Daily"
            chart={
                <RoomStatsChart
                    chart={chart}
                    currency={props.currency}
                    revenueLabel="Room revenue"
                />
            }
            report="occupancy"
            title="Daily"
            description="Rooms, guests and occupancy for each business date. Closed dates come from the night audit; the open date is live."
            emptyIcon={Percent}
            emptyTitle="No figures for these dates"
            emptyDescription="Figures start on the first closed business date. Pick another range."
            cells={cells}
            totalCells={totalCells}
        />
    );
}

function RoomTypeScreen({ tab, chart: _chart, ...props }: RoomTypeProps) {
    return (
        <ReportScreen
            {...props}
            embedded
            query={{ tab }}
            layoutLabel="Occupancy › By room type"
            report="occupancy-by-room-type"
            title="By room type"
            description="The nights on sale and sold of each room type, over the dates or for each day or month. A dorm counts each bed. By day takes at most 62 days."
            emptyIcon={BedDouble}
            emptyTitle="No figures for these dates"
            emptyDescription="Figures start on the first closed business date. Pick another range."
            cells={roomTypeCells}
            totalCells={totalCells}
        />
    );
}

export default function OccupancyReport({ tabs, ...props }: Props) {
    return (
        <>
            <Head title="Occupancy" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Occupancy"
                    description="Rooms, guests and occupancy, by date or by room type."
                />

                <TabLinks
                    activeTab={props.tab}
                    panelWidth="full"
                    className="flex-1 gap-4"
                    panelClassName="flex flex-1 flex-col"
                    tabs={occupancyTabs(tabs)}
                >
                    {props.tab === 'by-room-type' ? (
                        <RoomTypeScreen key={props.tab} {...props} />
                    ) : (
                        <DailyScreen key={props.tab} {...props} />
                    )}
                </TabLinks>
            </div>
        </>
    );
}

OccupancyReport.layout = (props: Pick<Props, 'tab' | 'tabs'>) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Occupancy', href: occupancy() }],
        occupancyTabs(props.tabs),
        props.tab,
    ),
});
