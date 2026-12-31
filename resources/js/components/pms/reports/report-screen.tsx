import { Head, router, usePage } from '@inertiajs/react';
import {
    BedDouble,
    Building2,
    CalendarDays,
    CalendarRange,
    CircleDot,
    CreditCard,
    Globe,
    Settings2,
    Tag,
    Target,
    UserRound,
    UserRoundCheck,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { BulkActionBar } from '@/components/pms/bulk-action-bar';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { DatePicker } from '@/components/pms/date-picker';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import {
    hiddenFromPicked,
    pickedFromHidden,
} from '@/components/pms/facility-filter';
import { FacilityFilterField } from '@/components/pms/facility-filter-field';
import type { FacilityFilterCopy } from '@/components/pms/facility-filter-field';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import type { MultiComboboxOption } from '@/components/pms/multi-combobox';
import { PageHeader } from '@/components/pms/page-header';
import { ReportExportMenu } from '@/components/pms/reports/report-export-menu';
import { ReportLayoutSheet } from '@/components/pms/reports/report-layout-sheet';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { toast } from '@/components/ui/toast';
import {
    reportDatePresets,
    reportDatePresetsForOneDate,
} from '@/lib/date-presets';

type Layout = App.Data.Reports.ReportLayoutData;
type Currency = App.Data.Property.CurrencyData | null;

/** A cell renderer by column key. A column with no renderer shows its value, or a dash when it is empty. */
export type ReportCells<TRow> = Record<
    string,
    (row: TRow, currency: Currency) => ReactNode
>;

/** A footer cell renderer by column key. It gets the figure of the total row (a count, or a decimal string). */
export type ReportTotalCells = Record<
    string,
    (figure: number | string, currency: Currency) => ReactNode
>;

type Props<TRow extends { key: number | string }> = {
    report: App.Enums.ReportKey;
    title: string;
    description: string;
    emptyIcon: LucideIcon;
    emptyTitle: string;
    emptyDescription: string;
    rows: Illuminate.LengthAwarePaginator<number, TRow>;
    sort: string;
    layout: Layout;
    canEditLayout: boolean;
    orientationOptions: EnumOption[];
    /** The first date. For a report of one date (`maxRangeDays` is null) this is the date. */
    from: string;
    to: string;
    maxRangeDays: number | null;
    currency: Currency;
    cells?: ReportCells<TRow>;
    /** The total row of the report, when it has one. It shows under the table in the visible columns. */
    totals?: App.Data.Reports.ReportTotals | null;
    totalCells?: ReportTotalCells;
    /** The grouping of a report that takes one, with its options for the Day / Month toggle. A disabled option does not fit the range. */
    group?: App.Enums.ReportGroup | null;
    groupOptions?: EnumOption[];
    /** The transaction code of a report that filters by one (`''` or null for every code), with its options. */
    code?: string | null;
    codeOptions?: EnumOption[];
    /** The staff filter of Payments (the user id as text, `''` or null for all staff), with its options, and Refunds only. */
    staff?: string | null;
    staffOptions?: EnumOption[];
    refundsOnly?: boolean;
    /** The date Payments filters folio payments by (`posted` or `received`), with its options for the toggle. */
    dateBasis?: string | null;
    dateBasisOptions?: EnumOption[];
    /** The Foreign only filter of the Police report. */
    foreignOnly?: boolean;
    /** The Boat not set filter of Arrivals and Departures; null or missing hides it. */
    boatNotSet?: boolean | null;
    /** A short note under the title, such as "Status as of today". */
    note?: string | null;
    /** A small summary table under the main table (Payments: the total for each method). */
    breakdown?: App.Data.Reports.ReportBreakdown | null;
    /** The quick dates of a range report, from `ReportKey::datePresets()`. Without it the standard list shows. */
    presets?: App.Enums.ReportDatePreset[] | null;
    /** The Bucket filter of Daily report › Charges (`''` or null for every bucket), with its options. */
    bucket?: string | null;
    bucketOptions?: EnumOption[];
    /** The search text of a report with a search (receipt, invoice, folio or booking number). Passing it (even empty) shows the search box. */
    search?: string;
    searchPlaceholder?: string;
    /** The Direction filter of the Boat manifest (`in` or `out`), with its options. */
    direction?: string | null;
    directionOptions?: EnumOption[];
    /** The picked facilities of Facility bookings (ids, empty for all), with their options for the filter field. */
    facilities?: string[] | null;
    facilityOptions?: App.Data.Facilities.FacilityFilterOptionData[];
    /** The words of the facility filter field. */
    facilityCopy?: FacilityFilterCopy;
    /** Groups the facility picker by kind, for a list with both kinds. */
    facilityGrouped?: boolean;
    /** The picked booking statuses of Facility bookings, with their options. */
    statuses?: string[] | null;
    statusOptions?: MultiComboboxOption[];
    /** Whose bookings Facility bookings keeps: `room`, `event` (non-room) or `''` for both, with its options. */
    bookingOwner?: string | null;
    bookingOwnerOptions?: EnumOption[];
    /** The sections of a report that has them. Such a report keeps its row order, so its headers do not sort. */
    sections?: App.Data.Reports.ReportSection[] | null;
    /** An action under the empty state, such as a link to the settings. */
    emptyAction?: ReactNode;
    /** Extra query values every visit keeps, such as the `tab` of a tabbed report page. */
    query?: Record<string, string>;
    /** Inside a tabbed report page: no page title or header, which the page draws above its tabs. */
    embedded?: boolean;
    /** The name in the Layout Sheet title, such as "Guest list › Arrivals". Defaults to the title. */
    layoutLabel?: string;
    /** Content between the header and the filters, such as the Boats and crew panel of the Boat manifest. */
    aside?: ReactNode;
    /** A chart of the whole range, between the filters and the table, such as the Occupancy chart. */
    chart?: ReactNode;
    /** Screen headings that replace the layout label of a column, such as the open tab's name on a grouped column. */
    columnLabels?: Record<string, string>;
};

const MAX_SELECTED = 500;

/** The icon beside each group label in the group toggle. */
const groupIcons: Record<App.Enums.ReportGroup, LucideIcon> = {
    day: CalendarDays,
    month: CalendarRange,
    method: CreditCard,
    staff: UserRound,
    room_type: BedDouble,
    source: Globe,
    rate_plan: Tag,
    status: CircleDot,
    sales_person: UserRoundCheck,
    market_segment: Target,
    company: Building2,
};

/**
 * The page of a report: the header, the dates, Layout and Export, the table with the resolved layout, row selection
 * with the floating bar, and the Layout Sheet. A report page passes its text and the cell renderers of the columns
 * that need more than text.
 */
export function ReportScreen<TRow extends { key: number | string }>({
    report,
    title,
    description,
    emptyIcon,
    emptyTitle,
    emptyDescription,
    rows,
    sort,
    layout,
    canEditLayout,
    orientationOptions,
    from,
    to,
    maxRangeDays,
    currency,
    cells = {},
    totals = null,
    totalCells = {},
    group = null,
    groupOptions = [],
    code = null,
    codeOptions = [],
    staff = null,
    staffOptions = [],
    refundsOnly,
    dateBasis,
    dateBasisOptions = [],
    foreignOnly,
    boatNotSet = null,
    breakdown = null,
    note = null,
    presets,
    direction = null,
    directionOptions = [],
    bucket = null,
    bucketOptions = [],
    search,
    searchPlaceholder = 'e.g. guest name or booking no.',
    facilities = null,
    facilityOptions = [],
    facilityCopy = {
        label: 'Facilities',
        itemLabel: 'Facility',
        allLabel: 'All facilities',
        sheetDescription: 'Tick the facilities to show in the report.',
    },
    facilityGrouped = false,
    statuses = null,
    statusOptions = [],
    bookingOwner = null,
    bookingOwnerOptions = [],
    sections = null,
    emptyAction = null,
    query,
    embedded = false,
    layoutLabel,
    aside = null,
    chart = null,
    columnLabels,
}: Props<TRow>) {
    const column = useMemo(() => dataTableColumns<TRow>(), []);
    const [draft, setDraft] = useState<Layout | null>(null);
    const [layoutOpen, setLayoutOpen] = useState(false);
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const clearSelection = useCallback(() => setSelected(new Set()), []);
    const active = draft ?? layout;
    const isOneDate = maxRangeDays === null;
    const dates = useMemo(
        (): Record<string, string> => ({
            ...(isOneDate ? { date: from } : { from, to }),
            ...(group ? { group } : {}),
            ...(code ? { code } : {}),
            ...(staff ? { staff } : {}),
            ...(refundsOnly ? { refunds: '1' } : {}),
            ...(dateBasis === 'received' ? { dates: dateBasis } : {}),
            ...(foreignOnly ? { foreign: '1' } : {}),
            ...(boatNotSet ? { no_boat: '1' } : {}),
            ...(direction ? { direction } : {}),
            ...(bucket ? { bucket } : {}),
            ...(search ? { search } : {}),
            ...(facilities?.length ? { facilities: facilities.join(',') } : {}),
            ...(statuses?.length ? { statuses: statuses.join(',') } : {}),
            ...(bookingOwner ? { owner: bookingOwner } : {}),
            // The tab of a tabbed page, so Export and the layout preview show what the tab shows.
            ...query,
        }),
        [
            isOneDate,
            from,
            to,
            group,
            code,
            staff,
            refundsOnly,
            dateBasis,
            foreignOnly,
            boatNotSet,
            direction,
            bucket,
            search,
            facilities,
            statuses,
            bookingOwner,
            query,
        ],
    );

    const visible = useMemo(
        () => active.columns.filter((item) => item.visible),
        [active],
    );

    const openLayout = () => {
        setDraft(layout);
        setLayoutOpen(true);
    };

    const closeLayout = () => {
        setLayoutOpen(false);
        setDraft(null);
    };

    const tableColumns = useMemo(
        () =>
            visible.map((item) =>
                column.accessor(
                    (row) => {
                        const value = (row as Record<string, unknown>)[
                            item.key
                        ];

                        return typeof value === 'object' && value !== null
                            ? (value as { label: string }).label
                            : (value as string | number | null);
                    },
                    {
                        id: item.key,
                        // A money column shows plain amounts, so its header carries the currency.
                        header:
                            item.money && currency
                                ? `${columnLabels?.[item.key] ?? item.label} (${currency.code})`
                                : (columnLabels?.[item.key] ?? item.label),
                        // A report with sections keeps its row order, so its headers do not sort.
                        enableSorting: !sections,
                        cell: (info) => {
                            const render = cells[item.key];

                            if (render) {
                                return render(info.row.original, currency);
                            }

                            const value = info.getValue();

                            return value === null ||
                                value === undefined ||
                                value === '' ? (
                                <span className="text-muted-foreground">—</span>
                            ) : (
                                value
                            );
                        },
                    },
                ),
            ),
        [column, visible, cells, currency, sections, columnLabels],
    );

    const columnAlign = useMemo(
        () => Object.fromEntries(visible.map((item) => [item.key, item.align])),
        [visible],
    );

    const { url, props } = usePage();
    const businessDay = props.businessDate?.date;
    const rangePresets = useMemo(
        () => (businessDay ? reportDatePresets(businessDay, presets) : []),
        [businessDay, presets],
    );
    const datePresets = useMemo(
        () => (businessDay ? reportDatePresetsForOneDate(businessDay) : []),
        [businessDay],
    );

    /** The cells of a total row in the visible columns, with its label in the first column that has no figure. */
    const totalRow = useCallback(
        (total: App.Data.Reports.ReportTotals): Record<string, ReactNode> => {
            const labelKey = visible.find(
                (item) => (total.figures[item.key] ?? null) === null,
            )?.key;

            return Object.fromEntries(
                visible.map((item) => {
                    const figure = total.figures[item.key];

                    if (figure === null || figure === undefined) {
                        return [
                            item.key,
                            item.key === labelKey
                                ? (total.label ?? 'Total')
                                : null,
                        ];
                    }

                    const render = totalCells[item.key];

                    return [
                        item.key,
                        render ? render(figure, currency) : figure,
                    ];
                }),
            );
        },
        [visible, totalCells, currency],
    );

    const footer = useMemo(
        () => (totals ? totalRow(totals) : undefined),
        [totals, totalRow],
    );

    const rowDecorations = useMemo(() => {
        const decorations: Record<
            string,
            {
                before?: ReactNode;
                after?: ReactNode;
                totals?: Record<string, ReactNode>;
            }
        > = {};

        for (const section of sections ?? []) {
            const keys = section.rowKeys.map(String);
            const first = keys[0];
            const last = keys[keys.length - 1];

            if (first === undefined || last === undefined) {
                continue;
            }

            decorations[first] = {
                ...decorations[first],
                before: section.title,
            };

            if (section.subtotal) {
                decorations[last] = {
                    ...decorations[last],
                    after: (
                        <span
                            className={
                                section.tone === 'warning'
                                    ? 'text-warning'
                                    : undefined
                            }
                        >
                            {section.subtotal}
                        </span>
                    ),
                };
            }

            if (section.totals) {
                decorations[last] = {
                    ...decorations[last],
                    totals: totalRow(section.totals),
                };
            }
        }

        return decorations;
    }, [sections, totalRow]);

    const visit = useCallback(
        (changes: {
            from?: string;
            to?: string;
            sort?: string;
            group?: App.Enums.ReportGroup;
            code?: string;
            staff?: string;
            refundsOnly?: boolean;
            dateBasis?: string;
            foreignOnly?: boolean;
            boatNotSet?: boolean;
            direction?: string;
            bucket?: string;
            search?: string;
            facilities?: string;
            statuses?: string;
            bookingOwner?: string;
        }) => {
            const next = {
                from,
                to,
                sort,
                group,
                code: code ?? '',
                staff: staff ?? '',
                refundsOnly: refundsOnly ?? false,
                dateBasis: dateBasis ?? '',
                foreignOnly: foreignOnly ?? false,
                boatNotSet: boatNotSet ?? false,
                direction: direction ?? '',
                bucket: bucket ?? '',
                search: search ?? '',
                facilities: facilities?.join(',') ?? '',
                statuses: statuses?.join(',') ?? '',
                bookingOwner: bookingOwner ?? '',
                ...changes,
            };

            if (
                next.from !== from ||
                next.to !== to ||
                next.group !== group ||
                next.code !== (code ?? '') ||
                next.staff !== (staff ?? '') ||
                next.refundsOnly !== (refundsOnly ?? false) ||
                next.dateBasis !== (dateBasis ?? '') ||
                next.foreignOnly !== (foreignOnly ?? false) ||
                next.boatNotSet !== (boatNotSet ?? false) ||
                next.direction !== (direction ?? '') ||
                next.bucket !== (bucket ?? '') ||
                next.search !== (search ?? '') ||
                next.facilities !== (facilities?.join(',') ?? '') ||
                next.statuses !== (statuses?.join(',') ?? '') ||
                next.bookingOwner !== (bookingOwner ?? '')
            ) {
                setSelected(new Set());
            }

            router.get(
                new URL(url, window.location.origin).pathname,
                {
                    ...(isOneDate
                        ? { date: next.from }
                        : { from: next.from, to: next.to }),
                    ...(next.group ? { group: next.group } : {}),
                    ...(next.code ? { code: next.code } : {}),
                    ...(next.staff ? { staff: next.staff } : {}),
                    ...(next.refundsOnly ? { refunds: '1' } : {}),
                    ...(next.dateBasis === 'received'
                        ? { dates: next.dateBasis }
                        : {}),
                    ...(next.foreignOnly ? { foreign: '1' } : {}),
                    ...(next.boatNotSet ? { no_boat: '1' } : {}),
                    ...(next.direction ? { direction: next.direction } : {}),
                    ...(next.bucket ? { bucket: next.bucket } : {}),
                    ...(next.search ? { search: next.search } : {}),
                    ...(next.facilities ? { facilities: next.facilities } : {}),
                    ...(next.statuses ? { statuses: next.statuses } : {}),
                    ...(next.bookingOwner ? { owner: next.bookingOwner } : {}),
                    ...(next.sort ? { sort: next.sort } : {}),
                    ...query,
                },
                { preserveState: true, preserveScroll: true, replace: true },
            );
        },
        [
            url,
            isOneDate,
            from,
            to,
            sort,
            group,
            code,
            staff,
            refundsOnly,
            dateBasis,
            foreignOnly,
            boatNotSet,
            direction,
            bucket,
            search,
            facilities,
            statuses,
            bookingOwner,
            query,
        ],
    );

    const changeSelection = (next: Set<string>) => {
        if (next.size > MAX_SELECTED) {
            toast.add({
                title: `You can select up to ${MAX_SELECTED} rows`,
                type: 'error',
            });

            return;
        }

        setSelected(next);
    };

    return (
        <>
            {!embedded && <Head title={title} />}

            <div
                className={
                    embedded
                        ? 'flex flex-1 flex-col gap-4'
                        : 'flex flex-1 flex-col gap-4 p-4'
                }
            >
                {!embedded && (
                    <PageHeader title={title} description={description} />
                )}

                {note && (
                    <p className="-mt-2 text-sm text-muted-foreground">
                        {note}
                    </p>
                )}

                {aside}

                <div className="flex flex-wrap items-center gap-2">
                    {isOneDate ? (
                        <DatePicker
                            value={from}
                            onChange={(next) =>
                                next && visit({ from: next, to: next })
                            }
                            presets={datePresets}
                            className="w-auto"
                        />
                    ) : (
                        <DateRangePicker
                            from={from}
                            to={to}
                            onChange={(nextFrom, nextTo) =>
                                visit({ from: nextFrom, to: nextTo })
                            }
                            presets={rangePresets}
                            maxDays={maxRangeDays}
                            weekStartsOn={1}
                            className="w-auto"
                        />
                    )}
                    {dateBasis && dateBasisOptions.length > 0 && (
                        <ToggleGroup
                            variant="outline"
                            spacing={0}
                            aria-label="Date"
                            value={[dateBasis]}
                            onValueChange={(values) => {
                                if (values[0]) {
                                    visit({ dateBasis: values[0] });
                                }
                            }}
                        >
                            {dateBasisOptions.map((option) => (
                                <ToggleGroupItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>
                    )}
                    {group && groupOptions.length > 0 && (
                        <ToggleGroup
                            variant="outline"
                            spacing={0}
                            aria-label="Group by"
                            value={[group]}
                            onValueChange={(values) => {
                                const next = groupOptions.find(
                                    (option) => option.value === values[0],
                                );

                                if (next) {
                                    visit({
                                        group: next.value as App.Enums.ReportGroup,
                                    });
                                }
                            }}
                        >
                            {groupOptions.map((option) => {
                                const Icon =
                                    groupIcons[
                                        option.value as App.Enums.ReportGroup
                                    ];

                                return (
                                    <ToggleGroupItem
                                        key={option.value}
                                        value={option.value}
                                        disabled={option.disabled}
                                    >
                                        {Icon && (
                                            <Icon data-icon="inline-start" />
                                        )}
                                        {option.label}
                                    </ToggleGroupItem>
                                );
                            })}
                        </ToggleGroup>
                    )}
                    {codeOptions.length > 0 && (
                        <SearchableSelect
                            options={codeOptions}
                            placeholder="All codes"
                            value={code ?? ''}
                            onValueChange={(next) => visit({ code: next })}
                            aria-label="Transaction code"
                            className="w-56"
                        />
                    )}
                    {(staffOptions.length > 0 || staff) && (
                        <SearchableSelect
                            options={staffOptions}
                            placeholder="All staff"
                            value={staff ?? ''}
                            onValueChange={(next) => visit({ staff: next })}
                            aria-label="Staff"
                            className="w-56"
                        />
                    )}
                    {bucketOptions.length > 0 && (
                        <EnumSelect
                            options={bucketOptions}
                            allLabel="All buckets"
                            value={bucket ?? ''}
                            onValueChange={(next) => visit({ bucket: next })}
                            aria-label="Bucket"
                            className="w-auto"
                        />
                    )}
                    {statusOptions.length > 0 && (
                        <div className="w-64">
                            <MultiCombobox
                                id="report-statuses"
                                name="statuses"
                                items={statusOptions}
                                value={statuses ?? []}
                                onValueChange={(next) =>
                                    visit({ statuses: next.join(',') })
                                }
                                placeholder="Tentative and Confirmed"
                                emptyLabel="No matching statuses."
                                maxChips={2}
                            />
                        </div>
                    )}
                    {bookingOwnerOptions.length > 0 && (
                        <ToggleGroup
                            variant="outline"
                            spacing={0}
                            value={[bookingOwner || 'all']}
                            onValueChange={(next) =>
                                next[0] &&
                                visit({
                                    bookingOwner:
                                        next[0] === 'all' ? '' : next[0],
                                })
                            }
                            aria-label="Booked on"
                        >
                            <ToggleGroupItem value="all">All</ToggleGroupItem>
                            {bookingOwnerOptions.map((option) => (
                                <ToggleGroupItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>
                    )}
                    {search !== undefined && (
                        <div className="min-w-56 flex-1 sm:max-w-sm">
                            <FilterBar
                                search={search}
                                onSearchChange={(next) =>
                                    visit({ search: next })
                                }
                                searchPlaceholder={searchPlaceholder}
                            />
                        </div>
                    )}
                    {direction && directionOptions.length > 0 && (
                        <ToggleGroup
                            variant="outline"
                            spacing={0}
                            value={[direction]}
                            onValueChange={(next) =>
                                next[0] && visit({ direction: next[0] })
                            }
                            aria-label="Direction"
                        >
                            {directionOptions.map((option) => (
                                <ToggleGroupItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>
                    )}
                    {refundsOnly !== undefined ? (
                        <Label className="flex items-center gap-2 text-sm font-normal">
                            <Checkbox
                                checked={refundsOnly}
                                onCheckedChange={(checked) =>
                                    visit({ refundsOnly: checked })
                                }
                            />
                            Refunds only
                        </Label>
                    ) : null}
                    {foreignOnly !== undefined ? (
                        <Label className="flex items-center gap-2 text-sm font-normal">
                            <Checkbox
                                checked={foreignOnly}
                                onCheckedChange={(checked) =>
                                    visit({ foreignOnly: checked })
                                }
                            />
                            Foreign only
                        </Label>
                    ) : null}
                    {boatNotSet !== null ? (
                        <Label className="flex items-center gap-2 text-sm font-normal">
                            <Checkbox
                                checked={boatNotSet}
                                onCheckedChange={(checked) =>
                                    visit({ boatNotSet: checked })
                                }
                            />
                            Boat not set
                        </Label>
                    ) : null}
                    <div className="ml-auto flex items-center gap-2">
                        {canEditLayout && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={openLayout}
                            >
                                <Settings2 data-icon="inline-start" />
                                Layout
                            </Button>
                        )}
                        <ReportExportMenu
                            report={report}
                            dates={dates}
                            sort={sort}
                            rowKeys={[...selected]}
                        />
                    </div>
                </div>

                {facilityOptions.length > 1 && (
                    <FacilityFilterField
                        id="report-facilities"
                        items={facilityOptions}
                        hidden={hiddenFromPicked(
                            facilityOptions.map((option) => option.id),
                            (facilities ?? []).map(Number),
                        )}
                        onHiddenChange={(hidden) =>
                            visit({
                                facilities: pickedFromHidden(
                                    facilityOptions.map((option) => option.id),
                                    hidden,
                                ).join(','),
                            })
                        }
                        copy={facilityCopy}
                        grouped={facilityGrouped}
                        pickUnavailable
                    />
                )}

                {chart}

                <DataTable
                    columns={tableColumns}
                    data={rows.data}
                    getRowId={(row) => String(row.key)}
                    sort={sort}
                    onSortChange={
                        sections
                            ? () => undefined
                            : (next) => visit({ sort: next })
                    }
                    columnAlign={columnAlign}
                    selection={{ selected, onChange: changeSelection }}
                    footer={footer}
                    rowDecorations={rowDecorations}
                    pagination={{
                        currentPage: rows.meta.current_page,
                        lastPage: rows.meta.last_page,
                        from: rows.meta.from,
                        to: rows.meta.to,
                        total: rows.meta.total,
                        prevUrl: rows.meta.prev_page_url,
                        nextUrl: rows.meta.next_page_url,
                    }}
                    empty={
                        <EmptyState
                            icon={emptyIcon}
                            title={emptyTitle}
                            description={emptyDescription}
                            action={emptyAction}
                        />
                    }
                />

                {breakdown && breakdown.rows.length > 0 && (
                    <div className="flex flex-col gap-2">
                        <h2 className="text-sm font-medium">
                            {breakdown.title}
                        </h2>
                        <div className="max-w-2xl overflow-hidden rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        {breakdown.headings.map(
                                            (heading, index) => (
                                                <TableHead
                                                    key={heading}
                                                    className={
                                                        index > 0
                                                            ? 'text-right'
                                                            : undefined
                                                    }
                                                >
                                                    {heading}
                                                </TableHead>
                                            ),
                                        )}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {breakdown.rows.map((line, lineIndex) => (
                                        <TableRow
                                            key={lineIndex}
                                            className={
                                                breakdown.subtotalRows.includes(
                                                    lineIndex,
                                                )
                                                    ? 'bg-muted/50 font-medium'
                                                    : undefined
                                            }
                                        >
                                            {line.map((cell, index) => (
                                                <TableCell
                                                    key={index}
                                                    className={
                                                        index > 0
                                                            ? 'text-right tabular-nums'
                                                            : undefined
                                                    }
                                                >
                                                    {cell}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                </TableBody>
                                <TableFooter>
                                    <TableRow>
                                        {breakdown.total.map((cell, index) => (
                                            <TableCell
                                                key={index}
                                                className={
                                                    index > 0
                                                        ? 'text-right tabular-nums'
                                                        : undefined
                                                }
                                            >
                                                {cell}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                </TableFooter>
                            </Table>
                        </div>
                    </div>
                )}

                <BulkActionBar count={selected.size} onClear={clearSelection}>
                    <ReportExportMenu
                        report={report}
                        dates={dates}
                        sort={sort}
                        rowKeys={[...selected]}
                        side="top"
                    />
                </BulkActionBar>
            </div>

            {canEditLayout && draft && (
                <ReportLayoutSheet
                    open={layoutOpen}
                    onOpenChange={(next) => {
                        if (next) {
                            setLayoutOpen(true);
                        } else {
                            closeLayout();
                        }
                    }}
                    report={report}
                    reportLabel={layoutLabel ?? title}
                    saved={layout}
                    draft={draft}
                    onDraftChange={setDraft}
                    orientations={orientationOptions}
                    dates={dates}
                    onDone={closeLayout}
                />
            )}
        </>
    );
}
