import {
    Building2,
    LogIn,
    LogOut,
    MoreHorizontal,
    Pencil,
    Plus,
    Printer,
    ReceiptText,
    Ship,
    UserRound,
    ChartPie,
    MessageSquareText,
    XCircle,
} from 'lucide-react';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { AddUnitSheet } from '@/components/pms/reservations/add-unit-sheet';
import { CheckInAllDialog } from '@/components/pms/reservations/check-in-all-dialog';
import { CancelReservationDialog } from '@/components/pms/reservations/cancel-reservation-dialog';
import { ChangeCompanyDialog } from '@/components/pms/reservations/change-company-dialog';
import { ChangeMarketSegmentDialog } from '@/components/pms/reservations/change-market-segment-dialog';
import { ChangeSalesPersonDialog } from '@/components/pms/reservations/change-sales-person-dialog';
import { EditRemarksDialog } from '@/components/pms/reservations/edit-remarks-dialog';
import { SetBoatsDialog } from '@/components/pms/reservations/set-boats-dialog';
import { UnitActionDialogs } from '@/components/pms/reservations/unit-actions-menu';
import {
    hasWaivableRoom,
    WaiveGroupTaxDialog,
} from '@/components/pms/reservations/waive-tax-dialog';
import { EditGroupDialog } from '@/components/pms/reservations/edit-group-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    bookingSummary,
    checkOut,
    confirmationLetter,
} from '@/routes/reservations';
import { receipts } from '@/routes/reservations/check-out';

/**
 * The page header buttons: Add unit (hidden once the reservation is closed) and More, which holds Edit group, Change company, Change sales person, Change market segment (when the property has segments) and Edit remarks (closed reservations too), for a group Check in all and Check out all (the group check-out page), the booking summary prints (the second one without prices, for a reservation with a company) and Check in and Check out of the one unit of a single-unit reservation (the unit menu's own Dialogs), Taxes paid elsewhere (`folio.waive-tax`, for the rooms chosen), Cancel reservation (one Dialog for several units, with `reservations.manage` while a unit is Confirmed) and Print receipts (one PDF with every receipt of the reservation; the server sends the payment ids only with payment.record). The prints show on closed reservations too.
 */
export function ReservationActions({
    canManage,
    reservation,
    billingModes,
    collectedTaxesPayers,
    addUnitOptions,
    canViewCompany,
    canCheckIn,
    canCheckOutAll,
    canCancelReservation,
    hasUnitToCheckIn,
    singleUnit,
    canWaiveFees,
    canOverrideRestrictions,
    paymentOptions,
    receiptPaymentIds,
    canOverrideCredit,
    companies,
    salesPeople,
    marketSegments,
    hasMarketSegments,
    remarkKinds,
    currency,
    linkedStays = [],
    hasBoats,
    boatSetup,
    boatDepartures,
    canWaiveTax,
    units,
    taxWaiverOptions,
    bookingSummaryTitle,
    confirmationLetterLanguages,
}: {
    canManage: boolean;
    reservation: App.Data.Reservations.ReservationData;
    billingModes: EnumOption[];
    collectedTaxesPayers: EnumOption[];
    addUnitOptions?: App.Data.Reservations.AddUnitOptionsData;
    canViewCompany: boolean;
    canCheckIn: boolean;
    canCheckOutAll: boolean;
    canCancelReservation: boolean;
    hasUnitToCheckIn: boolean;
    singleUnit: App.Data.Reservations.ReservationUnitData | null;
    canWaiveFees: boolean;
    canOverrideRestrictions: boolean;
    paymentOptions?: App.Data.Payments.PaymentFormOptionsData;
    receiptPaymentIds: number[];
    canOverrideCredit: boolean;
    companies?: App.Data.CityLedger.CompanyOptionData[];
    salesPeople?: App.Data.Reservations.SalesPersonOptionData[];
    marketSegments?: App.Data.Reservations.MarketSegmentData[];
    /** True when the property has any market segment, so Change market segment shows. */
    hasMarketSegments: boolean;
    remarkKinds: EnumOption[];
    currency: App.Data.Property.CurrencyData | null;
    /** The other live stays of this reservation's package; the Cancel reservation dialog warns about them. */
    linkedStays?: App.Data.Packages.ReservationPackageStayData[];
    hasBoats: boolean;
    boatSetup?: App.Data.Boats.BoatSetupUnitData[];
    boatDepartures?: App.Data.Boats.BoatDepartureOptionData[];
    canWaiveTax: boolean;
    units: App.Data.Reservations.ReservationUnitOptionData[];
    taxWaiverOptions?: App.Data.Reservations.UnitTaxWaiverFormData | null;
    /** The property's name for the booking summary, for example "Proforma invoice". */
    bookingSummaryTitle: string;
    /** The confirmation letter's languages, the one it prints in first. Null hides the item: no unit is live. */
    confirmationLetterLanguages: EnumOption[] | null;
}) {
    const [addingUnit, setAddingUnit] = useState(false);
    const [editingGroup, setEditingGroup] = useState(false);
    const [changingCompany, setChangingCompany] = useState(false);
    const [changingSalesPerson, setChangingSalesPerson] = useState(false);
    const [changingSegment, setChangingSegment] = useState(false);
    const [editingRemarks, setEditingRemarks] = useState(false);
    const [checkingInAll, setCheckingInAll] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [settingBoats, setSettingBoats] = useState(false);
    const [waivingTax, setWaivingTax] = useState(false);
    // The rooms ticked in Check in all when its Paid elsewhere… opened the waiver, so saving goes back to it.
    const [waiveFromCheckIn, setWaiveFromCheckIn] = useState<number[] | null>(
        null,
    );
    const [unitAction, setUnitAction] = useState<App.Enums.UnitAction | null>(
        null,
    );
    const [lastUnitAction, setLastUnitAction] =
        useState<App.Enums.UnitAction>('check-in');
    const chooseUnitAction = (next: App.Enums.UnitAction) => {
        setUnitAction(next);
        setLastUnitAction(next);
    };
    // A single-unit reservation gets the unit's own Check in and Check out here, whenever its menu offers them.
    const singleUnitItems = (singleUnit?.actions ?? []).filter(
        (item) =>
            item.key === 'check-in' ||
            item.key === 'check-out' ||
            item.key === 'check-out-as-day-use',
    );
    const canCheckInAll =
        canManage &&
        canCheckIn &&
        !reservation.isClosed &&
        hasUnitToCheckIn &&
        reservation.unitCount > 1;

    return (
        <>
            {canManage && !reservation.isClosed && (
                <Button onClick={() => setAddingUnit(true)}>
                    <Plus data-icon="inline-start" />
                    Add unit
                </Button>
            )}
            <DropdownMenu>
                <DropdownMenuTrigger
                    render={<Button variant="outline" />}
                    aria-label="More actions"
                >
                    <MoreHorizontal data-icon="inline-start" />
                    More
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-56">
                    {singleUnitItems.map((item) => (
                        <DropdownMenuItem
                            key={item.key}
                            disabled={item.disabled}
                            onClick={() => chooseUnitAction(item.key)}
                        >
                            {item.key === 'check-in' ? <LogIn /> : <LogOut />}
                            <span className="flex flex-col gap-1">
                                <span>{item.label}</span>
                                {item.note && (
                                    <span className="max-w-64 text-xs whitespace-normal text-muted-foreground">
                                        {item.note}
                                    </span>
                                )}
                            </span>
                        </DropdownMenuItem>
                    ))}
                    {canManage && (
                        <DropdownMenuItem onClick={() => setEditingGroup(true)}>
                            <Pencil />
                            Edit group
                        </DropdownMenuItem>
                    )}
                    {canCheckInAll && (
                        <DropdownMenuItem
                            onClick={() => setCheckingInAll(true)}
                        >
                            <LogIn />
                            Check in all
                        </DropdownMenuItem>
                    )}
                    {canCheckOutAll && (
                        <DropdownMenuItem
                            render={
                                <Link
                                    href={checkOut.url({
                                        reservation: reservation.id,
                                    })}
                                />
                            }
                        >
                            <LogOut />
                            Check out all
                        </DropdownMenuItem>
                    )}
                    {canManage && hasBoats && !reservation.isClosed && (
                        <DropdownMenuItem onClick={() => setSettingBoats(true)}>
                            <Ship />
                            Set boats
                        </DropdownMenuItem>
                    )}
                    {canManage && canViewCompany && !reservation.isClosed && (
                        <DropdownMenuItem
                            onClick={() => setChangingCompany(true)}
                        >
                            <Building2 />
                            Change company
                        </DropdownMenuItem>
                    )}
                    {canManage && (
                        <DropdownMenuItem
                            onClick={() => setChangingSalesPerson(true)}
                        >
                            <UserRound />
                            Change sales person
                        </DropdownMenuItem>
                    )}
                    {canManage &&
                        (hasMarketSegments ||
                            reservation.marketSegmentId !== null) && (
                            <DropdownMenuItem
                                onClick={() => setChangingSegment(true)}
                            >
                                <ChartPie />
                                Change market segment
                            </DropdownMenuItem>
                        )}
                    {canManage && (
                        <DropdownMenuItem
                            onClick={() => setEditingRemarks(true)}
                        >
                            <MessageSquareText />
                            Edit remarks
                        </DropdownMenuItem>
                    )}
                    {canWaiveTax && hasWaivableRoom(units) && (
                        <DropdownMenuItem onClick={() => setWaivingTax(true)}>
                            <ReceiptText />
                            Taxes paid elsewhere…
                        </DropdownMenuItem>
                    )}
                    <DropdownMenuItem
                        render={
                            <a
                                href={bookingSummary.url({
                                    reservation: reservation.id,
                                })}
                                target="_blank"
                                rel="noreferrer"
                            />
                        }
                    >
                        <Printer />
                        Print {bookingSummaryTitle.toLowerCase()}
                    </DropdownMenuItem>
                    {reservation.companyId !== null && (
                        <DropdownMenuItem
                            render={
                                <a
                                    href={bookingSummary.url(
                                        { reservation: reservation.id },
                                        { query: { prices: 0 } },
                                    )}
                                    target="_blank"
                                    rel="noreferrer"
                                />
                            }
                        >
                            <Printer />
                            Print without prices
                        </DropdownMenuItem>
                    )}
                    {confirmationLetterLanguages !== null &&
                        (confirmationLetterLanguages.length > 1 ? (
                            <DropdownMenuSub>
                                <DropdownMenuSubTrigger>
                                    <Printer />
                                    Print confirmation letter
                                </DropdownMenuSubTrigger>
                                <DropdownMenuSubContent>
                                    {confirmationLetterLanguages.map(
                                        (language) => (
                                            <DropdownMenuItem
                                                key={language.value}
                                                render={
                                                    <a
                                                        href={confirmationLetter.url(
                                                            {
                                                                reservation:
                                                                    reservation.id,
                                                            },
                                                            {
                                                                query: {
                                                                    locale: language.value,
                                                                },
                                                            },
                                                        )}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    />
                                                }
                                            >
                                                {language.label}
                                            </DropdownMenuItem>
                                        ),
                                    )}
                                </DropdownMenuSubContent>
                            </DropdownMenuSub>
                        ) : (
                            <DropdownMenuItem
                                render={
                                    <a
                                        href={confirmationLetter.url({
                                            reservation: reservation.id,
                                        })}
                                        target="_blank"
                                        rel="noreferrer"
                                    />
                                }
                            >
                                <Printer />
                                Print confirmation letter
                            </DropdownMenuItem>
                        ))}
                    {canCancelReservation && (
                        <DropdownMenuItem
                            variant="destructive"
                            onClick={() => setCancelling(true)}
                        >
                            <XCircle />
                            Cancel reservation
                        </DropdownMenuItem>
                    )}
                    {receiptPaymentIds.length > 0 && (
                        <DropdownMenuItem
                            render={
                                <a
                                    href={receipts.url(
                                        { reservation: reservation.id },
                                        {
                                            query: {
                                                payments: receiptPaymentIds,
                                            },
                                        },
                                    )}
                                    target="_blank"
                                    rel="noreferrer"
                                />
                            }
                        >
                            <ReceiptText />
                            Print receipts
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            {canManage && (
                <AddUnitSheet
                    open={addingUnit}
                    onOpenChange={setAddingUnit}
                    reservationId={reservation.id}
                    companyId={reservation.companyId}
                    options={addUnitOptions}
                    currency={currency}
                    stayType={reservation.stayType}
                />
            )}
            {canWaiveTax && (
                <WaiveGroupTaxDialog
                    open={waivingTax}
                    onOpenChange={(open) => {
                        setWaivingTax(open);

                        if (!open) {
                            setWaiveFromCheckIn(null);
                        }
                    }}
                    reservationId={reservation.id}
                    units={units}
                    options={taxWaiverOptions}
                    unitIds={waiveFromCheckIn ?? undefined}
                    onSaved={
                        waiveFromCheckIn !== null
                            ? () => {
                                  setWaivingTax(false);
                                  setWaiveFromCheckIn(null);
                                  setCheckingInAll(true);
                              }
                            : undefined
                    }
                />
            )}
            {singleUnit !== null && singleUnitItems.length > 0 && (
                <UnitActionDialogs
                    reservationId={reservation.id}
                    unit={singleUnit}
                    canWaiveFees={canWaiveFees}
                    canOverrideRestrictions={canOverrideRestrictions}
                    paymentOptions={paymentOptions}
                    currency={currency}
                    action={unitAction}
                    lastAction={lastUnitAction}
                    onChoose={chooseUnitAction}
                    onClose={() => setUnitAction(null)}
                />
            )}
            {canCheckInAll && (
                <CheckInAllDialog
                    open={checkingInAll}
                    onOpenChange={setCheckingInAll}
                    reservation={reservation}
                    paymentOptions={paymentOptions}
                    currency={currency}
                    onWaiveTax={
                        canWaiveTax
                            ? (unitIds) => {
                                  setCheckingInAll(false);
                                  setWaiveFromCheckIn(unitIds);
                                  setWaivingTax(true);
                              }
                            : undefined
                    }
                />
            )}
            {canCancelReservation && (
                <CancelReservationDialog
                    open={cancelling}
                    onOpenChange={setCancelling}
                    reservation={reservation}
                    canWaiveFees={canWaiveFees}
                    currency={currency}
                    linkedStays={linkedStays}
                />
            )}
            {canManage && (
                <EditGroupDialog
                    open={editingGroup}
                    onOpenChange={setEditingGroup}
                    reservation={reservation}
                    billingModes={billingModes}
                    collectedTaxesPayers={collectedTaxesPayers}
                />
            )}
            {canManage && hasBoats && (
                <SetBoatsDialog
                    open={settingBoats}
                    onOpenChange={setSettingBoats}
                    reservationId={reservation.id}
                    units={boatSetup}
                    departures={boatDepartures}
                />
            )}
            {canManage && (
                <ChangeMarketSegmentDialog
                    open={changingSegment}
                    onOpenChange={setChangingSegment}
                    reservation={reservation}
                    marketSegments={marketSegments}
                />
            )}
            {canManage && (
                <EditRemarksDialog
                    open={editingRemarks}
                    onOpenChange={setEditingRemarks}
                    reservation={reservation}
                    remarkKinds={remarkKinds}
                />
            )}
            {canManage && (
                <ChangeSalesPersonDialog
                    open={changingSalesPerson}
                    onOpenChange={setChangingSalesPerson}
                    reservation={reservation}
                    salesPeople={salesPeople}
                />
            )}
            {canManage && canViewCompany && (
                <ChangeCompanyDialog
                    open={changingCompany}
                    onOpenChange={setChangingCompany}
                    reservation={reservation}
                    companies={companies}
                    canOverrideCredit={canOverrideCredit}
                />
            )}
        </>
    );
}
