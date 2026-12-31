import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    BedDouble,
    Bus,
    CreditCard,
    History,
    LayoutGrid,
    Mail,
    Receipt,
    Star,
    Users,
} from 'lucide-react';
import { useCameFrom } from '@/hooks/use-came-from';
import type { EnumOption } from '@/components/pms/enum-select';
import { BookingSourceBadge } from '@/components/pms/booking-source-badge';
import { DateText } from '@/components/pms/date-text';
import { ReservationFacilitiesTab } from '@/components/pms/facilities/reservation-facilities-tab';
import { FolioRail } from '@/components/pms/folio/folio-rail';
import { FolioTab } from '@/components/pms/folio/folio-tab';
import { MoneyText } from '@/components/pms/money-text';
import { SettlePastStayDialog } from '@/components/pms/folio/settle-past-stay-dialog';
import { PaymentProofReview } from '@/components/pms/payments/payment-proof-review';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { RegistrationCardSheet } from '@/components/pms/registration-card/registration-card-sheet';
import { ReservationActions } from '@/components/pms/reservations/reservation-actions';
import { ActivityTab } from '@/components/pms/reservations/activity-tab';
import { ChangeNightPriceDialog } from '@/components/pms/reservations/change-night-price-dialog';
import { AddOnsTab } from '@/components/pms/reservations/add-ons-tab';
import { EmailsTab } from '@/components/pms/reservations/emails-tab';
import { GuestsRail } from '@/components/pms/reservations/guests-rail';
import { GuestsTab } from '@/components/pms/reservations/guests-tab';
import { guestGroups } from '@/components/pms/reservations/guest-rows';
import { useGuestsView } from '@/components/pms/reservations/use-guests-view';
import { AddDayTripSheet } from '@/components/pms/facilities/add-day-trip-sheet';
import { AddTripStayDialog } from '@/components/pms/reservations/add-trip-stay-dialog';
import { PayTripSheet } from '@/components/pms/reservations/pay-trip-sheet';
import { ReservationPackageCard } from '@/components/pms/reservations/reservation-package-card';
import { ReservationRemarksStrip } from '@/components/pms/reservations/reservation-remarks-strip';
import { BookingDetailsSheet } from '@/components/pms/reservations/booking-details-sheet';
import { ReservationSummary } from '@/components/pms/reservations/reservation-summary';
import { StatusByUnitPopover } from '@/components/pms/reservations/status-by-unit-popover';
import { Workspace } from '@/components/pms/workspace';
import { SummaryToggle } from '@/components/pms/summary-toggle';
import { UnitsAllTable } from '@/components/pms/reservations/units-all-table';
import type { RoomQrData } from '@/components/pms/reservations/room-qr-card';
import { UnitsList, UnitsTab } from '@/components/pms/reservations/units-tab';
import { TransportTab } from '@/components/pms/reservations/transport-tab';
import { useViewChoice } from '@/components/pms/use-view-choice';
import { ViewChoiceToggle } from '@/components/pms/view-choice-toggle';
import { useSummaryHidden } from '@/components/pms/use-summary-hidden';
import { Badge } from '@/components/ui/badge';
import {
    activity as activityTab,
    addOns as addOnsTab,
    emails as emailsTab,
    facilities as facilitiesTab,
    folio as folioTab,
    guests as guestsTab,
    index,
    transport as transportTab,
    show,
} from '@/routes/reservations';
import { show as showGuest } from '@/routes/guests';
import { reservationOwner } from '@/components/pms/folio/folio-owner';

type Tab =
    | 'units'
    | 'guests'
    | 'add-ons'
    | 'facilities'
    | 'transport'
    | 'folio'
    | 'emails'
    | 'activity';

type Props = {
    reservation: App.Data.Reservations.ReservationData;
    money: App.Data.Reservations.ReservationMoneyData;
    /** The property's name for the booking summary, for example "Proforma invoice". */
    bookingSummaryTitle: string;
    /** False when no unit is live. */
    canPrintConfirmationLetter: boolean;
    confirmationLetter?: App.Data.Reservations.ConfirmationLetterSheetData | null;
    registrationCard?: App.Data.Registration.RegistrationCardSheetData | null;
    testBooking: App.Data.Shared.BadgeData | null;
    paymentSchedule: App.Data.Reservations.PaymentScheduleData | null;
    agentBill: App.Data.Reservations.AgentBillData | null;
    /** The cross-property package this reservation is part of, or null. */
    package: App.Data.Packages.ReservationPackageData | null;
    /** True when the reservation page offers Add stay to trip: a live booking at a lodge in a property group. */
    canAddTripStay: boolean;
    /** The whole trip's total, paid and balance, for a trip with another stay; else null. */
    tripMoney: App.Data.Packages.TripMoneyData | null;
    canPayTrip: boolean;
    canInvoiceTrip: boolean;
    canReopenTripInvoice: boolean;
    canSettleTrip: boolean;
    /** Loaded when the Add stay to trip dialog opens. */
    addTripStayOptions?: App.Data.Packages.AddTripStayOptionsData | null;
    /** True when the page offers Add day trip: as Add stay to trip, when a lodge of the group has a tour. */
    canAddDayTrip: boolean;
    /** Loaded when the Add day trip Sheet opens. */
    addDayTripOptions?: App.Data.Packages.AddDayTripOptionsData | null;
    proofsWaiting: number;
    paymentProofs: App.Data.Payments.PaymentProofData[];
    proofPaymentMethods: { value: string; label: string }[];
    units: App.Data.Reservations.ReservationUnitOptionData[];
    tab: Tab;
    autoAssignRooms: boolean;
    currency: App.Data.Property.CurrencyData | null;
    canManage: boolean;
    canCheckIn: boolean;
    canCheckOutAll: boolean;
    receiptPaymentIds: number[];
    canCancelReservation: boolean;
    hasUnitToCheckIn: boolean;
    singleUnit: App.Data.Reservations.ReservationUnitData | null;
    canWaiveFees: boolean;
    canWaiveTax: boolean;
    canUpdatePriceParts: boolean;
    taxWaiverOptions?: App.Data.Reservations.UnitTaxWaiverFormData | null;
    canOverrideRestrictions: boolean;
    billingModes: EnumOption[];
    collectedTaxesPayers: EnumOption[];
    manualReasons: EnumOption[];
    canViewCompany: boolean;
    canOverrideCredit: boolean;
    companies?: App.Data.CityLedger.CompanyOptionData[];
    bookingDetailsOptions?: App.Data.Reservations.BookingDetailsOptionsData;
    salesPeople?: App.Data.Reservations.SalesPersonOptionData[];
    marketSegments?: App.Data.Reservations.MarketSegmentData[];
    hasMarketSegments: boolean;
    remarkKinds: EnumOption[];
    addUnitOptions?: App.Data.Reservations.AddUnitOptionsData;
    chargeItems?: App.Data.Reservations.ChargeItemOptionData[];
    chargeCodes?: App.Data.Reservations.ChargeCodeOptionData[];
    folioDiscounts?: App.Data.Folio.FolioDiscountOptionData[];
    paymentOptions?: App.Data.Payments.PaymentFormOptionsData;
    hasBoats?: boolean;
    hasFacilities?: boolean;
    facilityBookings?: App.Data.Facilities.FacilityBookingRowData[];
    canBookFacility?: boolean;
    canCreateChargeToFolio?: boolean;
    facilities?: App.Data.Facilities.FacilityOptionData[];
    chargeToOptions?: App.Data.Facilities.ChargeToOptionData[];
    defaultChargeTo?: Record<string, string | null>;
    facilityDefaultDate?: string;
    hasTransport?: boolean;
    legRows?: App.Data.Transportation.TransportLegRowData[];
    /** "included" on a partner lodge's stay of a package: a new transfer starts as In package. */
    newTransferChargeType?: App.Enums.TransportChargeType | null;
    transportRoutes?: App.Data.Transfers.TransferRouteData[];
    chargeTypes?: Partial<Record<App.Enums.TransportMode, EnumOption[]>>;
    tours?: App.Data.Facilities.TourOptionData[];
    boatDepartures?: App.Data.Boats.BoatDepartureOptionData[];
    boatSetup?: App.Data.Boats.BoatSetupUnitData[];
    unit?: App.Data.Reservations.ReservationUnitData | null;
    unitRows?: App.Data.Reservations.ReservationUnitRowData[];
    canChangePrice?: boolean;
    doorPins?: App.Data.DoorLocks.UnitDoorPinsData | null;
    keyCards?: App.Data.Keyport.UnitKeyCardsData | null;
    roomQr?: RoomQrData | null;
    lockProviders?: string[];
    guests?: App.Data.Reservations.ReservationGuestData[];
    canManageGuests?: boolean;
    canViewDocuments?: boolean;
    identityDocumentTypes?: EnumOption[];
    countries?: EnumOption[];
    genders?: EnumOption[];
    locales?: EnumOption[];
    addOns?: App.Data.Reservations.ReservationAddOnData[];
    extraBeds?: App.Data.ExtraBeds.ReservationExtraBedsData | null;
    folios?: App.Data.Folio.FolioRailItemData[];
    folio?: App.Data.Folio.FolioData | null;
    canManageRouting?: boolean;
    routingRules?: App.Data.Folio.RoutingRulesData | null;
    creditInvoice?: App.Data.CityLedger.ArInvoiceData | null;
    manualLines?: Record<number, App.Data.Folio.ManualLineData>;
    manualFolios?: App.Data.Folio.ManualFolioOptionData[];
    oldFolioUrl?: string | null;
    settlePastStayUrl?: string | null;
    manualTaxes?: App.Data.Catalogues.ChargeItemTaxData[];
    voucher: { kinds: { value: string; label: string }[]; maxLines: number };
    /** True when the booking has a sent guest email: the Emails tab shows. */
    hasGuestEmails: boolean;
    guestEmails?: App.Data.Notifications.GuestEmailSendRowData[];
    guestEmailCopy?: App.Data.Notifications.GuestEmailCopyData | null;
    activity?: Illuminate.LengthAwarePaginator<
        number,
        App.Data.Reservations.ReservationActivityData
    >;
};

/** The tabs of the reservation page, for the tab bar and the breadcrumbs. Activities & facilities and Transport show when their feature is on, Emails once the guest was sent one. */
function reservationTabs(
    reservationId: number,
    hasFacilities: boolean,
    hasTransport: boolean,
    hasGuestEmails: boolean,
): TabLink[] {
    const key = { reservation: reservationId };

    return [
        {
            value: 'units',
            label: 'Units',
            icon: BedDouble,
            href: show.url(key),
        },
        {
            value: 'guests',
            label: 'Guests',
            icon: Users,
            href: guestsTab.url(key),
        },
        {
            value: 'add-ons',
            label: 'Add-ons',
            icon: Receipt,
            href: addOnsTab.url(key),
        },
        ...(hasFacilities
            ? [
                  {
                      value: 'facilities',
                      label: 'Activities & facilities',
                      icon: LayoutGrid,
                      href: facilitiesTab.url(key),
                  },
              ]
            : []),
        ...(hasTransport
            ? [
                  {
                      value: 'transport',
                      label: 'Transport',
                      icon: Bus,
                      href: transportTab.url(key),
                  },
              ]
            : []),
        {
            value: 'folio',
            label: 'Folio',
            icon: CreditCard,
            href: folioTab.url(key),
        },
        ...(hasGuestEmails
            ? [
                  {
                      value: 'emails',
                      label: 'Emails',
                      icon: Mail,
                      href: emailsTab.url(key),
                  },
              ]
            : []),
        {
            value: 'activity',
            label: 'Activity logs',
            icon: History,
            href: activityTab.url(key),
        },
    ];
}

export default function ReservationShow({
    reservation,
    money,
    bookingSummaryTitle,
    canPrintConfirmationLetter,
    confirmationLetter,
    registrationCard,
    testBooking,
    paymentSchedule,
    agentBill,
    package: packageStay,
    canAddTripStay,
    addTripStayOptions,
    canAddDayTrip,
    addDayTripOptions,
    tripMoney,
    canPayTrip,
    canInvoiceTrip,
    canReopenTripInvoice,
    canSettleTrip,
    proofsWaiting,
    paymentProofs,
    proofPaymentMethods,
    units,
    tab,
    autoAssignRooms,
    currency,
    canManage,
    canCheckIn,
    canCheckOutAll,
    receiptPaymentIds,
    canCancelReservation,
    hasUnitToCheckIn,
    singleUnit,
    canWaiveFees,
    canWaiveTax,
    canUpdatePriceParts,
    taxWaiverOptions,
    canOverrideRestrictions,
    billingModes,
    collectedTaxesPayers,
    manualReasons,
    canViewCompany,
    canOverrideCredit,
    companies,
    bookingDetailsOptions,
    salesPeople,
    marketSegments,
    hasMarketSegments,
    remarkKinds,
    addUnitOptions,
    chargeItems,
    chargeCodes,
    folioDiscounts,
    paymentOptions,
    hasBoats = false,
    hasFacilities = false,
    facilityBookings = [],
    canBookFacility = false,
    canCreateChargeToFolio = false,
    facilities = [],
    chargeToOptions = [],
    defaultChargeTo = {},
    facilityDefaultDate = '',
    hasTransport = false,
    legRows = [],
    newTransferChargeType = null,
    transportRoutes = [],
    chargeTypes = {},
    tours = [],
    boatDepartures,
    boatSetup,
    unit = null,
    unitRows = [],
    canChangePrice = false,
    doorPins = null,
    keyCards = null,
    roomQr = null,
    lockProviders = [],
    guests = [],
    canManageGuests = false,
    canViewDocuments = false,
    identityDocumentTypes = [],
    countries = [],
    genders = [],
    locales = [],
    addOns = [],
    extraBeds = null,
    folios = [],
    folio = null,
    canManageRouting = false,
    routingRules,
    creditInvoice,
    manualLines = {},
    manualFolios,
    oldFolioUrl = null,
    settlePastStayUrl = null,
    manualTaxes,
    voucher,
    hasGuestEmails,
    guestEmails,
    activity,
}: Props) {
    const back = useCameFrom(show.url({ reservation: reservation.id }), {
        href: index.url(),
        label: 'Reservations',
    });
    const tabs = reservationTabs(
        reservation.id,
        hasFacilities,
        hasTransport,
        hasGuestEmails,
    );

    const [cardGuestId, setCardGuestId] = useState<number | null>(null);
    const [cardOpen, setCardOpen] = useState(false);
    const [addingTripStay, setAddingTripStay] = useState(false);
    const [addingDayTrip, setAddingDayTrip] = useState(false);
    const [payingTrip, setPayingTrip] = useState(false);
    const openCard = (unitGuestId: number) => {
        setCardGuestId(unitGuestId);
        setCardOpen(true);
    };

    // `?card=` opens the card sheet once. It leaves the URL, so a reload does not open it again.
    useEffect(() => {
        const url = new URL(window.location.href);
        const unitGuestId = Number(url.searchParams.get('card'));

        if (unitGuestId > 0) {
            url.searchParams.delete('card');
            router.replace({
                url: url.pathname + url.search,
                preserveScroll: true,
                preserveState: true,
            });
            openCard(unitGuestId);
        }
    }, []);

    const [editingDetails, setEditingDetails] = useState(false);
    const [summaryHidden, toggleSummary] = useSummaryHidden();
    const [guestsView, setGuestsView] = useGuestsView();
    const [unitsView, setUnitsView] = useViewChoice('reservations.units-view');
    const unitsAll = tab === 'units' && unitsView === 'all' && units.length > 1;
    const unitsToggle =
        units.length > 1 ? (
            <ViewChoiceToggle
                view={unitsView}
                onViewChange={setUnitsView}
                allLabel="All units"
            />
        ) : undefined;
    const summaryToggle = (
        <SummaryToggle
            hidden={summaryHidden}
            onToggle={toggleSummary}
            className="max-lg:hidden"
        />
    );
    const openUnit = (unitId: number) => {
        setUnitsView('grouped');
        router.get(
            show.url(
                { reservation: reservation.id },
                { query: { unit: unitId } },
            ),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };
    const [pickedGroup, setPickedGroup] = useState<string | null>(null);
    const groups = guestGroups(guests, units);
    const grouped =
        tab === 'guests' && guestsView === 'grouped' && units.length > 1;
    const activeGroup =
        groups.find((group) => group.key === pickedGroup)?.key ??
        groups[0]?.key ??
        'none';
    const [correcting, setCorrecting] = useState<{
        unitId: number;
        nightId: number;
    } | null>(null);
    const [correctingOpen, setCorrectingOpen] = useState(false);
    const correctPrice = (row: App.Data.Folio.FolioRowData) => {
        if (row.unitId === null || row.unitNightId === null) {
            return;
        }

        setCorrecting({ unitId: row.unitId, nightId: row.unitNightId });
        setCorrectingOpen(true);
    };

    const list =
        tab === 'folio' && folio !== null && folios.length > 1 ? (
            <FolioRail
                reservationId={reservation.id}
                items={folios}
                activeKey={folio.key}
                currency={currency}
            />
        ) : grouped && groups.length > 1 ? (
            <GuestsRail
                groups={groups}
                activeKey={activeGroup}
                onSelect={setPickedGroup}
            />
        ) : tab === 'units' &&
          !unitsAll &&
          unit !== null &&
          units.length > 1 ? (
            <UnitsList
                reservationId={reservation.id}
                units={units}
                activeUnitId={unit.id}
                autoAssignRooms={autoAssignRooms}
            />
        ) : undefined;

    return (
        <>
            <Head title={reservation.reference} />

            <RegistrationCardSheet
                open={cardOpen}
                onOpenChange={setCardOpen}
                unitGuestId={cardGuestId}
                sheet={registrationCard}
            />
            {canPayTrip && tripMoney && (
                <PayTripSheet
                    open={payingTrip}
                    onOpenChange={setPayingTrip}
                    reservationId={reservation.id}
                    money={tripMoney}
                    paymentOptions={paymentOptions}
                    currency={currency}
                />
            )}
            {canAddTripStay && (
                <AddTripStayDialog
                    open={addingTripStay}
                    onOpenChange={setAddingTripStay}
                    reservationId={reservation.id}
                    reference={reservation.reference}
                    options={addTripStayOptions}
                    currency={currency}
                />
            )}
            {canAddDayTrip && (
                <AddDayTripSheet
                    open={addingDayTrip}
                    onOpenChange={setAddingDayTrip}
                    reservationId={reservation.id}
                    options={addDayTripOptions}
                    currency={currency}
                />
            )}

            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 lg:overflow-hidden">
                <PageHeader
                    title={
                        reservation.groupName === null &&
                        reservation.booker.id !== null ? (
                            <Link
                                href={showGuest.url({
                                    guest: reservation.booker.id,
                                })}
                                className="underline-offset-4 hover:underline"
                            >
                                {reservation.title}
                            </Link>
                        ) : (
                            reservation.title
                        )
                    }
                    description={
                        <span className="flex flex-col gap-0.5">
                            <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                <span>
                                    Ref{' '}
                                    <strong className="font-semibold text-foreground">
                                        {reservation.reference}
                                    </strong>
                                </span>
                                <span>
                                    · Code{' '}
                                    <strong className="font-semibold text-foreground">
                                        {reservation.shortCode}
                                    </strong>
                                </span>
                                <span>
                                    ·{' '}
                                    <DateText date={reservation.firstArrival} />{' '}
                                    →{' '}
                                    <DateText
                                        date={reservation.lastDeparture}
                                    />
                                </span>
                                <span>
                                    · {reservation.unitCount}{' '}
                                    {reservation.unitCount === 1
                                        ? 'unit'
                                        : 'units'}
                                </span>
                                {reservation.externalReference && (
                                    <span>
                                        · Ext. ref{' '}
                                        <strong className="font-semibold text-foreground">
                                            {reservation.externalReference}
                                        </strong>
                                    </span>
                                )}
                                {reservation.otaCommission && (
                                    <span>
                                        · OTA commission{' '}
                                        <strong className="font-semibold text-foreground tabular-nums">
                                            <MoneyText
                                                amount={
                                                    reservation.otaCommission
                                                }
                                                currency={currency}
                                            />
                                        </strong>
                                    </span>
                                )}
                            </span>
                        </span>
                    }
                    badge={
                        <>
                            <BookingSourceBadge
                                source={reservation.source}
                                size="sm"
                            />
                            {testBooking && (
                                <StatusBadge status={testBooking} />
                            )}
                            {reservation.isGroup && (
                                <Badge variant="outline">Group</Badge>
                            )}
                            {reservation.booker.isVip && (
                                <Badge variant="outline">
                                    <Star
                                        data-icon="inline-start"
                                        className="fill-current text-warning"
                                    />
                                    VIP
                                </Badge>
                            )}
                            {reservation.booker.isBlacklisted && (
                                <Badge variant="destructive">Blacklisted</Badge>
                            )}
                            <StatusByUnitPopover
                                status={reservation.status}
                                units={units}
                            />
                        </>
                    }
                    back={back}
                    actions={
                        <ReservationActions
                            onAddTripStay={
                                canAddTripStay && !packageStay
                                    ? () => setAddingTripStay(true)
                                    : undefined
                            }
                            onAddDayTrip={
                                canAddDayTrip && !packageStay
                                    ? () => setAddingDayTrip(true)
                                    : undefined
                            }
                            linkedStays={
                                packageStay?.stays.filter(
                                    (stay) =>
                                        !stay.isThis &&
                                        !stay.isThirdParty &&
                                        !stay.isCancelled,
                                ) ?? []
                            }
                            canManage={canManage}
                            reservation={reservation}
                            billingModes={billingModes}
                            collectedTaxesPayers={collectedTaxesPayers}
                            addUnitOptions={addUnitOptions}
                            canCheckIn={canCheckIn}
                            canCheckOutAll={canCheckOutAll}
                            canCancelReservation={canCancelReservation}
                            hasUnitToCheckIn={hasUnitToCheckIn}
                            singleUnit={singleUnit}
                            canWaiveFees={canWaiveFees}
                            canOverrideRestrictions={canOverrideRestrictions}
                            paymentOptions={paymentOptions}
                            hasBoats={hasBoats}
                            boatDepartures={boatDepartures}
                            canWaiveTax={canWaiveTax}
                            canUpdatePriceParts={canUpdatePriceParts}
                            units={units}
                            taxWaiverOptions={taxWaiverOptions}
                            bookingSummaryTitle={bookingSummaryTitle}
                            canPrintConfirmationLetter={
                                canPrintConfirmationLetter
                            }
                            confirmationLetter={confirmationLetter}
                            boatSetup={boatSetup}
                            receiptPaymentIds={receiptPaymentIds}
                            remarkKinds={remarkKinds}
                            currency={currency}
                        />
                    }
                />

                <ReservationRemarksStrip remarks={reservation.remarks} />
                <TabLinks
                    tabs={tabs}
                    activeTab={tab}
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
                >
                    <Workspace
                        asideLabel="Reservation summary"
                        list={list}
                        hideAside={
                            (tab === 'folio' ||
                                tab === 'guests' ||
                                tab === 'units') &&
                            summaryHidden &&
                            'lg'
                        }
                        aside={
                            <div className="flex flex-col gap-4">
                                {packageStay && (
                                    <ReservationPackageCard
                                        value={packageStay}
                                        reservationId={reservation.id}
                                        onAddStay={
                                            canAddTripStay
                                                ? () => setAddingTripStay(true)
                                                : undefined
                                        }
                                        onAddDayTrip={
                                            canAddDayTrip
                                                ? () => setAddingDayTrip(true)
                                                : undefined
                                        }
                                        money={tripMoney}
                                        currency={currency}
                                        onPay={
                                            canPayTrip
                                                ? () => setPayingTrip(true)
                                                : undefined
                                        }
                                        canInvoice={canInvoiceTrip}
                                        canReopenInvoice={canReopenTripInvoice}
                                        canSettle={canSettleTrip}
                                    />
                                )}
                                <ReservationSummary
                                    reservation={reservation}
                                    money={money}
                                    paymentSchedule={paymentSchedule}
                                    agentBill={agentBill}
                                    proofsWaiting={proofsWaiting}
                                    canViewCompany={canViewCompany}
                                    onEditDetails={
                                        canManage
                                            ? () => setEditingDetails(true)
                                            : undefined
                                    }
                                    currency={currency}
                                />
                            </div>
                        }
                    >
                        {tab === 'guests' ? (
                            <GuestsTab
                                reservationId={reservation.id}
                                guests={guests}
                                units={units}
                                canManage={canManage}
                                canManageGuests={canManageGuests}
                                canViewDocuments={canViewDocuments}
                                identityDocumentTypes={identityDocumentTypes}
                                countries={countries}
                                genders={genders}
                                locales={locales}
                                view={guestsView}
                                onViewChange={setGuestsView}
                                activeGroup={activeGroup}
                                summaryHidden={summaryHidden}
                                onToggleSummary={toggleSummary}
                                cardOpen={cardOpen}
                                onOpenCard={openCard}
                            />
                        ) : tab === 'add-ons' ? (
                            <AddOnsTab
                                reservationId={reservation.id}
                                addOns={addOns}
                                extraBeds={extraBeds}
                                units={units}
                                chargeItems={chargeItems}
                                canManage={canManage}
                                currency={currency}
                            />
                        ) : tab === 'facilities' ? (
                            <ReservationFacilitiesTab
                                reservationId={reservation.id}
                                bookings={facilityBookings}
                                canBook={canBookFacility}
                                canCreateFolio={canCreateChargeToFolio}
                                facilities={facilities}
                                tours={tours}
                                chargeToOptions={chargeToOptions}
                                defaultChargeTo={defaultChargeTo}
                                defaultDate={facilityDefaultDate}
                                canViewCompany={canViewCompany}
                                companies={companies}
                                currency={currency}
                            />
                        ) : tab === 'transport' ? (
                            <TransportTab
                                reservationId={reservation.id}
                                rows={legRows}
                                newTransferChargeType={newTransferChargeType}
                                routes={transportRoutes}
                                chargeTypes={chargeTypes}
                                boatSetup={boatSetup ?? []}
                                departures={boatDepartures}
                                currency={currency}
                            />
                        ) : tab === 'folio' ? (
                            <div className="flex flex-col gap-6">
                                <FolioTab
                                    owner={reservationOwner(reservation.id)}
                                    units={units}
                                    folio={folio}
                                    chargeItems={chargeItems}
                                    chargeCodes={chargeCodes}
                                    folioDiscounts={folioDiscounts}
                                    manualReasons={manualReasons}
                                    paymentOptions={paymentOptions}
                                    tripAmountToPay={tripMoney?.amountToPay}
                                    canViewCompany={canViewCompany}
                                    companies={companies}
                                    canManageRouting={canManageRouting}
                                    routingRules={routingRules}
                                    creditInvoice={creditInvoice}
                                    manualLines={manualLines}
                                    manualFolios={manualFolios}
                                    oldFolioUrl={oldFolioUrl}
                                    manualTaxes={manualTaxes}
                                    voucher={voucher}
                                    summaryHidden={summaryHidden}
                                    onToggleSummary={toggleSummary}
                                    onCorrectPrice={correctPrice}
                                    currency={currency}
                                />
                                {paymentProofs.length > 0 && (
                                    <section className="flex flex-col gap-2">
                                        <h2 className="text-base font-medium">
                                            Payment proofs
                                        </h2>
                                        <PaymentProofReview
                                            reservationId={reservation.id}
                                            proofs={paymentProofs}
                                            methods={proofPaymentMethods}
                                            currency={currency}
                                        />
                                    </section>
                                )}
                                {settlePastStayUrl && (
                                    <SettlePastStayDialog
                                        manualUrl={settlePastStayUrl}
                                    />
                                )}
                            </div>
                        ) : tab === 'emails' && guestEmails ? (
                            <EmailsTab emails={guestEmails} />
                        ) : tab === 'activity' && activity ? (
                            <ActivityTab activity={activity} />
                        ) : unitsAll ? (
                            <UnitsAllTable
                                reservationId={reservation.id}
                                rows={unitRows}
                                units={units}
                                canChangeDates={canManage}
                                canWaiveFees={canWaiveFees}
                                canOverrideRestrictions={
                                    canOverrideRestrictions
                                }
                                canChangePrice={canChangePrice}
                                hasBoats={hasBoats}
                                toggle={unitsToggle}
                                summaryToggle={summaryToggle}
                                autoAssignRooms={autoAssignRooms}
                                currency={currency}
                                onOpenUnit={openUnit}
                                canEditNotes={canManage}
                                remarkKinds={remarkKinds}
                            />
                        ) : (
                            <UnitsTab
                                reservationId={reservation.id}
                                unit={unit}
                                units={units}
                                viewToggle={unitsToggle}
                                summaryToggle={summaryToggle}
                                showStatus={units.length > 1}
                                doorPins={doorPins}
                                keyCards={keyCards}
                                roomQr={roomQr}
                                lockProviders={lockProviders}
                                autoAssignRooms={autoAssignRooms}
                                canWaiveFees={canWaiveFees}
                                canOverrideRestrictions={
                                    canOverrideRestrictions
                                }
                                paymentOptions={paymentOptions}
                                currency={currency}
                                hasBoats={hasBoats}
                                boatDepartures={boatDepartures}
                                remarkKinds={remarkKinds}
                            />
                        )}
                    </Workspace>
                </TabLinks>
                {canManage && (
                    <BookingDetailsSheet
                        open={editingDetails}
                        onOpenChange={setEditingDetails}
                        reservation={reservation}
                        options={bookingDetailsOptions}
                        companies={companies}
                        salesPeople={salesPeople}
                        marketSegments={marketSegments}
                        hasMarketSegments={hasMarketSegments}
                        canViewCompany={canViewCompany}
                        canOverrideCredit={canOverrideCredit}
                    />
                )}
                {correcting !== null && (
                    <ChangeNightPriceDialog
                        open={correctingOpen}
                        onOpenChange={setCorrectingOpen}
                        reservationId={reservation.id}
                        unitId={correcting.unitId}
                        title={
                            units.find(
                                (option) => option.id === correcting.unitId,
                            )?.label ?? ''
                        }
                        initialNightIds={[correcting.nightId]}
                        currency={currency}
                    />
                )}
            </div>
        </>
    );
}

ReservationShow.layout = (props: {
    reservation: App.Data.Reservations.ReservationData;
    tab: Tab;
    hasFacilities?: boolean;
    hasTransport?: boolean;
    hasGuestEmails?: boolean;
}) => ({
    variant: 'fixed',
    breadcrumbs: withTabCrumb(
        [
            { title: 'Reservations', href: index() },
            {
                title: props.reservation.reference,
                href: show({ reservation: props.reservation.id }),
            },
        ],
        reservationTabs(
            props.reservation.id,
            props.hasFacilities ?? false,
            props.hasTransport ?? false,
            props.hasGuestEmails ?? false,
        ),
        props.tab,
    ),
});
