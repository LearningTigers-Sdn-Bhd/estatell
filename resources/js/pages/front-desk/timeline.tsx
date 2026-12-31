import { Head, router } from '@inertiajs/react';
import { ChartGantt } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { FacilityDaySheet } from '@/components/pms/facilities/facility-day-sheet';
import type { FacilityDayCell } from '@/components/pms/facilities/facility-day-sheet';
import { TimelineBookFacility } from '@/components/pms/facilities/timeline-book-facility';
import type { TimelineBookingCell } from '@/components/pms/facilities/timeline-book-facility';
import type { DateGridHandle } from '@/components/pms/grid/date-grid';
import { NewBookingMenu } from '@/components/pms/reservations/new-booking-menu';
import { rangePlans } from '@/components/pms/rate-plans/rate-range';
import { RateRangeSheet } from '@/components/pms/rate-plans/rate-range-sheet';
import type { RateRange } from '@/components/pms/rate-plans/rate-range-sheet';
import { BlockRoomDialog } from '@/components/pms/stay-view/cell-actions';
import type { BlockCell } from '@/components/pms/stay-view/cell-actions';
import { filterStays } from '@/components/pms/stay-view/filter-stays';
import { NO_FOLDS } from '@/components/pms/stay-view/fold-rows';
import { FullScreenButton } from '@/components/pms/grid/full-screen-button';
import { HidingToolbar } from '@/components/pms/grid/hiding-toolbar';
import { StayPeekSheet } from '@/components/pms/stay-view/stay-peek-sheet';
import {
    StayViewFilterRow,
    StayViewFiltersToggle,
} from '@/components/pms/stay-view/stay-view-filters';
import { StayViewSettings } from '@/components/pms/stay-view/stay-view-settings';
import {
    CellValueMenu,
    GroupByMenu,
} from '@/components/pms/stay-view/view-menus';
import { StayViewTimeline } from '@/components/pms/stay-view/stay-view-timeline';
import { sellsBothKinds } from '@/components/pms/stay-view/summarize-inventory';
import {
    ExtendDaysMenu,
    StayViewToolbar,
} from '@/components/pms/stay-view/stay-view-toolbar';
import {
    queryString,
    viewQuery,
} from '@/components/pms/stay-view/stay-view-url';
import type { DateWindow } from '@/components/pms/stay-view/stay-view-url';
import {
    planChoices,
    MIXED_ROOM_TYPES_HINT,
    mixesRoomTypes,
    resolveChoice,
} from '@/components/pms/stay-view/nightly-rate';
import { useStayViewGrouping } from '@/components/pms/stay-view/use-stay-view-grouping';
import { useStayViewPreferences } from '@/components/pms/stay-view/use-stay-view-preferences';
import { Collapsible } from '@/components/ui/collapsible';
import { timeline } from '@/routes/front-desk';
import { useFullScreen } from '@/hooks/use-full-screen';
import { update as updateTimelineSettings } from '@/routes/settings/timeline';

/**
 * A Grid calendar page: no page header. The toolbar is the top of the page and the grid takes the rest of the window.
 */
export default function Timeline({
    window: stayWindow,
    rooms,
    stays,
    blocks,
    dayUses,
    rates,
    facilities,
    facilityCells,
    filters: initialFilters,
    groupingOptions,
    statusOptions,
    weekendDays,
    currency,
    canViewReservations,
    canViewEvents,
    canBookFacility,
    canManageEvents,
    canBookWalkIn,
    tourFacilityIds,
    canManageReservations,
    offersTrips,
    canOverrideRestrictions,
    canWaiveFees,
    canBlockRooms,
    canEditRates,
    ratesReachChannels,
    canViewReports,
    canViewSessionGuests,
    blockReasons,
    maxBlockNights,
    timelineSettings,
    occupancyPositionOptions,
    occupancyRowsOptions,
    canManageTimelineSettings,
}: {
    window: App.Data.StayView.StayViewWindowData;
    rooms: App.Data.StayView.RoomRowData[];
    stays: App.Data.StayView.StayData[];
    blocks: App.Data.StayView.BlockData[];
    dayUses: App.Data.StayView.DayUseData[];
    rates: App.Data.StayView.RatePriceRowData[];
    /** Null when the Facilities feature is off. */
    facilities: App.Data.Facilities.FacilityTimelineRowData[] | null;
    facilityCells: App.Data.Facilities.FacilityDayCellData[];
    filters: App.Data.StayView.StayViewFiltersData;
    groupingOptions: { value: string; label: string }[];
    statusOptions: { value: string; label: string }[];
    weekendDays: number[];
    currency: App.Data.Property.CurrencyData | null;
    canViewReservations: boolean;
    canViewEvents: boolean;
    /** `facilities.book` with the feature on: the day peek offers + Book. */
    canBookFacility: boolean;
    canManageEvents: boolean;
    canBookWalkIn: boolean;
    /** The facilities a day tour runs on. */
    tourFacilityIds: number[];
    canManageReservations: boolean;
    /** The lodge is in a group or a package has an itinerary: the New menu lists Trip. */
    offersTrips: boolean;
    canOverrideRestrictions: boolean;
    canWaiveFees: boolean;
    canBlockRooms: boolean;
    canEditRates: boolean;
    /** The property is on a channel manager, so a rate saved here also goes to the OTAs. */
    ratesReachChannels: boolean;
    /** `reports.view`: the day Sheet links to the Facility bookings report. */
    canViewReports: boolean;
    /** `reservations.view` or `events.view`: the cell menu offers View sessions. */
    canViewSessionGuests: boolean;
    blockReasons: { value: string; label: string }[];
    maxBlockNights: number;
    /** The choices every staff member shares. */
    timelineSettings: App.Data.StayView.TimelineSettingsData;
    occupancyPositionOptions: {
        value: App.Enums.OccupancyPosition;
        label: string;
    }[];
    occupancyRowsOptions: {
        value: App.Enums.TimelineOccupancyRows;
        label: string;
    }[];
    /** `settings.manage`: the property's Timeline choices can be changed. */
    canManageTimelineSettings: boolean;
}) {
    const gridRef = useRef<DateGridHandle>(null);
    const [filters, setFilters] = useStayViewGrouping(initialFilters);
    const [peekUnitId, setPeekUnitId] = useState<number | null>(null);
    const [blockCell, setBlockCell] = useState<BlockCell | null>(null);
    const [bookingCell, setBookingCell] = useState<TimelineBookingCell | null>(
        null,
    );
    const [dayCell, setDayCell] = useState<FacilityDayCell | null>(null);
    const [rateRange, setRateRange] = useState<RateRange | null>(null);
    const [preferences, updatePreferences] = useStayViewPreferences();
    // Plans picked in the sheet or the rate row last for this visit; the property's default comes back on reload.
    const [visitPlanIds, setVisitPlanIds] = useState<number[] | null>(null);
    const rateChoice = {
        ratePlanId: timelineSettings.defaultRatePlanId,
        ratePlanIds: visitPlanIds ?? undefined,
    };
    // Saved for the property at once, shown before the server answers.
    const saveShared = (change: {
        occupancy_position?: App.Enums.OccupancyPosition;
        occupancy_rows?: App.Enums.TimelineOccupancyRows;
        default_rate_plan_id?: number | null;
    }) =>
        router
            .optimistic<{
                timelineSettings: App.Data.StayView.TimelineSettingsData;
            }>((props) => ({
                timelineSettings: {
                    occupancyPosition:
                        change.occupancy_position ??
                        props.timelineSettings.occupancyPosition,
                    occupancyRows:
                        change.occupancy_rows ??
                        props.timelineSettings.occupancyRows,
                    defaultRatePlanId:
                        change.default_rate_plan_id === undefined
                            ? props.timelineSettings.defaultRatePlanId
                            : change.default_rate_plan_id,
                },
            }))
            .put(updateTimelineSettings.url(), change, {
                preserveScroll: true,
                preserveState: true,
                only: ['timelineSettings'],
            });
    const bookFacility =
        canBookFacility &&
        (canViewReservations || canViewEvents || canBookWalkIn)
            ? (
                  facility: App.Data.Facilities.FacilityTimelineRowData,
                  date: string,
              ) =>
                  setBookingCell({
                      facilityId: facility.id,
                      facilityName: facility.name,
                      date,
                  })
            : undefined;
    const ratePlanIds = resolveChoice(rates, rateChoice).ratePlanIds;
    // On a phone the grid's corner has no room for this, so Settings says it too.
    const ratesHint = useMemo(
        () =>
            mixesRoomTypes(
                filterStays(rooms, stays, filters).rooms,
                filters.groupBy,
            )
                ? MIXED_ROOM_TYPES_HINT
                : undefined,
        [rooms, stays, filters],
    );
    const range: DateWindow = { from: stayWindow.from, to: stayWindow.to };

    const hrefFor = (target: DateWindow) =>
        timeline.url() + queryString(viewQuery(target, filters));

    const href = hrefFor(range);
    const [fullScreen, setFullScreen] = useFullScreen();

    // The filters live in the URL so a view can be bookmarked. Only the address changes; nothing is requested.
    useEffect(() => {
        window.history.replaceState(window.history.state, '', href);
    }, [href]);

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <Head title="Timeline View" />
            {rooms.length === 0 ? (
                <div className="pt-4">
                    <EmptyState
                        icon={ChartGantt}
                        title="No rooms yet"
                        description="Add a room type and its rooms in settings, then the stays show here."
                    />
                </div>
            ) : (
                <>
                    <HidingToolbar
                        toolbar={
                            <Collapsible
                                className="px-4 pt-4"
                                open={preferences.filtersOpen}
                                onOpenChange={(filtersOpen) =>
                                    updatePreferences({ filtersOpen })
                                }
                            >
                                <StayViewToolbar
                                    window={range}
                                    today={stayWindow.today}
                                    filters={filters}
                                    onFiltersChange={setFilters}
                                    groupingOptions={groupingOptions}
                                    hrefFor={hrefFor}
                                    onScrollToToday={() =>
                                        gridRef.current?.scrollToDate(
                                            stayWindow.today,
                                        )
                                    }
                                    filtersButton={
                                        <StayViewFiltersToggle
                                            filters={filters}
                                            open={preferences.filtersOpen}
                                        />
                                    }
                                    viewMenus={
                                        <>
                                            <GroupByMenu
                                                filters={filters}
                                                onFiltersChange={setFilters}
                                                groupingOptions={
                                                    groupingOptions
                                                }
                                            />
                                            <CellValueMenu
                                                cellValue={
                                                    preferences.cellValue
                                                }
                                                onCellValueChange={(
                                                    cellValue,
                                                ) =>
                                                    updatePreferences({
                                                        cellValue,
                                                        folds: NO_FOLDS,
                                                    })
                                                }
                                            />
                                        </>
                                    }
                                    newMenu={
                                        canManageReservations && (
                                            <NewBookingMenu
                                                offersTrips={offersTrips}
                                                back="timeline"
                                                iconOnlyOnPhones
                                            />
                                        )
                                    }
                                    fullScreenButton={
                                        <FullScreenButton
                                            fullScreen={fullScreen}
                                            onChange={setFullScreen}
                                        />
                                    }
                                    settingsButton={
                                        <StayViewSettings
                                            layout={preferences.layout}
                                            onLayoutChange={(layout) =>
                                                updatePreferences({ layout })
                                            }
                                            occupancyRows={
                                                timelineSettings.occupancyRows
                                            }
                                            occupancyRowsOptions={
                                                sellsBothKinds(rooms)
                                                    ? occupancyRowsOptions
                                                    : undefined
                                            }
                                            onOccupancyRowsChange={
                                                canManageTimelineSettings
                                                    ? (occupancy_rows) =>
                                                          saveShared({
                                                              occupancy_rows,
                                                          })
                                                    : undefined
                                            }
                                            occupancyPosition={
                                                timelineSettings.occupancyPosition
                                            }
                                            occupancyPositionOptions={
                                                occupancyPositionOptions
                                            }
                                            onOccupancyPositionChange={
                                                canManageTimelineSettings
                                                    ? (occupancy_position) =>
                                                          saveShared({
                                                              occupancy_position,
                                                          })
                                                    : undefined
                                            }
                                            defaultRatePlanId={
                                                timelineSettings.defaultRatePlanId ===
                                                null
                                                    ? ''
                                                    : String(
                                                          timelineSettings.defaultRatePlanId,
                                                      )
                                            }
                                            onDefaultRatePlanChange={
                                                canManageTimelineSettings
                                                    ? (
                                                          default_rate_plan_id,
                                                      ) => {
                                                          setVisitPlanIds(null);
                                                          saveShared({
                                                              default_rate_plan_id,
                                                          });
                                                      }
                                                    : undefined
                                            }
                                            showRoomStatus={
                                                preferences.showRoomStatus
                                            }
                                            onShowRoomStatusChange={(
                                                showRoomStatus,
                                            ) =>
                                                updatePreferences({
                                                    showRoomStatus,
                                                })
                                            }
                                            onFoldAll={(all) =>
                                                updatePreferences({
                                                    folds: { all, flipped: [] },
                                                })
                                            }
                                            showRates={preferences.showRates}
                                            onShowRatesChange={(showRates) =>
                                                updatePreferences({ showRates })
                                            }
                                            planOptions={planChoices(rates).map(
                                                (plan) => ({
                                                    value: String(plan.id),
                                                    label: plan.name,
                                                }),
                                            )}
                                            ratePlanIds={ratePlanIds.map(
                                                String,
                                            )}
                                            onRatePlanIdsChange={(ids) =>
                                                setVisitPlanIds(ids.map(Number))
                                            }
                                            ratesHint={ratesHint}
                                            editRates={preferences.editRates}
                                            onEditRatesChange={
                                                canEditRates
                                                    ? (editRates) =>
                                                          updatePreferences({
                                                              editRates,
                                                          })
                                                    : undefined
                                            }
                                            showFacilities={
                                                preferences.showFacilities
                                            }
                                            onShowFacilitiesChange={
                                                facilities === null
                                                    ? undefined
                                                    : (showFacilities) =>
                                                          updatePreferences({
                                                              showFacilities,
                                                          })
                                            }
                                        />
                                    }
                                />
                                <StayViewFilterRow
                                    rooms={rooms}
                                    filters={filters}
                                    onFiltersChange={setFilters}
                                    statusOptions={statusOptions}
                                />
                            </Collapsible>
                        }
                    >
                        <StayViewTimeline
                            gridRef={gridRef}
                            pinKey="timeline"
                            window={stayWindow}
                            weekendDays={weekendDays}
                            rooms={rooms}
                            stays={stays}
                            blocks={blocks}
                            dayUses={dayUses}
                            rates={rates}
                            facilities={
                                facilities !== null &&
                                preferences.showFacilities
                                    ? facilities
                                    : []
                            }
                            facilityCells={facilityCells}
                            filters={filters}
                            showRates={preferences.showRates}
                            cellValue={preferences.cellValue}
                            occupancyPosition={
                                timelineSettings.occupancyPosition
                            }
                            occupancyRows={timelineSettings.occupancyRows}
                            density={
                                preferences.layout === 'compact'
                                    ? 'oneLine'
                                    : 'default'
                            }
                            showRoomStatus={preferences.showRoomStatus}
                            renderAfterDates={() => (
                                <ExtendDaysMenu
                                    window={range}
                                    hrefFor={hrefFor}
                                />
                            )}
                            folds={preferences.folds}
                            onFoldsChange={(folds) =>
                                updatePreferences({ folds })
                            }
                            rateChoice={rateChoice}
                            currency={currency}
                            canViewReservations={canViewReservations}
                            onBookFacility={bookFacility}
                            onViewFacilityDay={
                                canViewSessionGuests
                                    ? (facility, date) =>
                                          setDayCell({ facility, date })
                                    : undefined
                            }
                            canManageReservations={canManageReservations}
                            canOverrideRestrictions={canOverrideRestrictions}
                            canWaiveFees={canWaiveFees}
                            canBlockRooms={canBlockRooms}
                            onOpenStay={setPeekUnitId}
                            onBlockRoom={setBlockCell}
                            onEditRate={
                                canEditRates && preferences.editRates
                                    ? setRateRange
                                    : undefined
                            }
                            onRateChoiceChange={(choice) =>
                                setVisitPlanIds(choice.ratePlanIds)
                            }
                        />
                    </HidingToolbar>
                    <StayPeekSheet
                        stay={
                            stays.find((stay) => stay.unitId === peekUnitId) ??
                            null
                        }
                        stays={stays}
                        rooms={rooms}
                        currency={currency}
                        canViewReservations={canViewReservations}
                        canManageReservations={canManageReservations}
                        onSelect={setPeekUnitId}
                        onClose={() => setPeekUnitId(null)}
                    />
                    <FacilityDaySheet
                        cell={bookingCell === null ? dayCell : null}
                        canViewReports={canViewReports}
                        onBook={bookFacility}
                        onClose={() => setDayCell(null)}
                    />
                    <TimelineBookFacility
                        cell={bookingCell}
                        onClose={() => setBookingCell(null)}
                        canViewReservations={canViewReservations}
                        canViewEvents={canViewEvents}
                        canManageEvents={canManageEvents}
                        canBookWalkIn={canBookWalkIn}
                        tourFacilityIds={tourFacilityIds}
                        currency={currency}
                    />
                    <RateRangeSheet
                        target={rateRange}
                        roomTypeName={
                            rates.find(
                                (row) =>
                                    row.roomTypeId === rateRange?.roomTypeId,
                            )?.roomTypeName ?? ''
                        }
                        plansFor={(from) =>
                            rateRange === null
                                ? []
                                : rangePlans(rates, rateRange.roomTypeId, from)
                        }
                        today={stayWindow.today}
                        currency={currency}
                        reload={['rates']}
                        back="timeline"
                        onChannelManager={ratesReachChannels}
                        onClose={() => setRateRange(null)}
                    />
                    <BlockRoomDialog
                        cell={blockCell}
                        rooms={rooms}
                        reasons={blockReasons}
                        today={stayWindow.today}
                        maxNights={maxBlockNights}
                        onClose={() => setBlockCell(null)}
                    />
                </>
            )}
        </div>
    );
}

Timeline.layout = {
    variant: 'fixed',
    breadcrumbs: [{ title: 'Timeline View', href: timeline() }],
};
