import { Head } from '@inertiajs/react';
import { LayoutGrid, MapIcon, Tent } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { EnumOption } from '@/components/pms/enum-select';
import type { FacilityFilterCopy } from '@/components/pms/facility-filter-field';
import type { MultiComboboxOption } from '@/components/pms/multi-combobox';
import { PageHeader } from '@/components/pms/page-header';
import { ReportScreen } from '@/components/pms/reports/report-screen';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { facilityBookings } from '@/routes/reports';

type Row = App.Data.Reports.FacilityBookingRow;
type Layout = App.Data.Reports.ReportLayoutData;

type Tab = {
    value: string;
    label: string;
    href: string;
};

type Props = {
    rows: Illuminate.LengthAwarePaginator<number, Row>;
    sections: App.Data.Reports.ReportSection[];
    sort: string;
    layout: Layout;
    canEditLayout: boolean;
    orientationOptions: EnumOption[];
    from: string;
    to: string;
    maxRangeDays: number | null;
    presets: App.Enums.ReportDatePreset[];
    currency: App.Data.Property.CurrencyData | null;
    /** The open tab: `all`, `activities` or `facilities`. */
    tab: string;
    /** The tab links, empty when the property has only one kind. */
    tabs: Tab[];
    facilities: string[];
    facilityOptions: App.Data.Facilities.FacilityFilterOptionData[];
    statuses: string[];
    statusOptions: MultiComboboxOption[];
    /** Whose bookings show: `room`, `event` (non-room) or `''` for both. */
    bookingOwner: string;
    bookingOwnerOptions: EnumOption[];
};

const TITLE = 'Activities & facilities';
const DESCRIPTION =
    'Who uses each activity and facility, how many and where to find them, by date and time. Each group shows the places booked against the capacity.';

const screens: Record<
    string,
    { icon: LucideIcon; copy: FacilityFilterCopy; emptyDescription: string }
> = {
    all: {
        icon: LayoutGrid,
        copy: {
            label: 'Activities & facilities',
            itemLabel: 'Activity or facility',
            allLabel: 'All activities & facilities',
            sheetDescription:
                'Tick the activities and facilities to show in the report.',
        },
        emptyDescription:
            'Nothing is booked on these dates with the statuses picked.',
    },
    activities: {
        icon: MapIcon,
        copy: {
            label: 'Activities',
            itemLabel: 'Activity',
            allLabel: 'All activities',
            sheetDescription: 'Tick the activities to show in the report.',
        },
        emptyDescription:
            'No activity is booked on these dates with the statuses picked.',
    },
    facilities: {
        icon: Tent,
        copy: {
            label: 'Facilities',
            itemLabel: 'Facility',
            allLabel: 'All facilities',
            sheetDescription: 'Tick the facilities to show in the report.',
        },
        emptyDescription:
            'No facility is booked on these dates with the statuses picked.',
    },
};

/** The report tabs, for the tab bar and the breadcrumbs. */
function reportTabs(tabs: Tab[]): TabLink[] {
    return tabs.map((item) => ({
        ...item,
        icon: (screens[item.value] ?? screens.all).icon,
    }));
}

/**
 * Facility bookings, with All, Activities and Facilities tab links when the property has both kinds. Every tab is the
 * same report; the server keeps the tab's kind. See docs/33-facilities/07-activities.md#facility-bookings-report.
 */
/**
 * The screen of the open tab. Without tabs (one kind only) it is the screen of that kind, so the filter field names
 * what the list holds.
 */
function screenFor(
    tab: string,
    tabs: Tab[],
    options: Props['facilityOptions'],
) {
    if (tabs.length > 0) {
        return screens[tab] ?? screens.all;
    }

    return options.every((option) => option.kind === 'activity') &&
        options.length > 0
        ? screens.activities
        : screens.facilities;
}

export default function FacilityBookingsReport({ tab, tabs, ...props }: Props) {
    const screen = screenFor(tab, tabs, props.facilityOptions);
    const report = (
        <ReportScreen
            key={tab}
            {...props}
            embedded={tabs.length > 0}
            query={tab === 'all' ? undefined : { tab }}
            report="facility-bookings"
            title={TITLE}
            description={DESCRIPTION}
            facilityCopy={screen.copy}
            facilityGrouped={tabs.length > 0 && tab === 'all'}
            emptyIcon={Tent}
            emptyTitle="No bookings"
            emptyDescription={screen.emptyDescription}
        />
    );

    if (tabs.length === 0) {
        return report;
    }

    return (
        <>
            <Head title={TITLE} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader title={TITLE} description={DESCRIPTION} />

                <TabLinks
                    activeTab={tab}
                    panelWidth="full"
                    className="flex-1 gap-4"
                    panelClassName="flex flex-1 flex-col"
                    tabs={reportTabs(tabs)}
                >
                    {report}
                </TabLinks>
            </div>
        </>
    );
}

FacilityBookingsReport.layout = (props: Pick<Props, 'tab' | 'tabs'>) => ({
    breadcrumbs: withTabCrumb(
        [{ title: TITLE, href: facilityBookings() }],
        reportTabs(props.tabs),
        props.tab,
    ),
});
