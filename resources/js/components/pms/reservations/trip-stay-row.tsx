import { Trash2, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/pms/date-text';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { MoneyText } from '@/components/pms/money-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { TableCell, TableRow } from '@/components/ui/table';
import { planOpenToCompany } from './booking-lines';
import { PACKAGE_PLAN, stayPlans, stayRoomTypes } from './package-booking';
import type { PackageLegRow } from './package-booking';
import { StayRangePicker } from './stay-range-picker';
import type { StayQuote, useNightAvailability } from './use-trip-stays';

type Lodge = App.Data.Packages.TripLodgeOptionData;

/**
 * One stay of the New trip page. A paid stay picks its lodge, rate plan and room type, shows how many of each room type
 * are free for its dates, and its price from its own lodge's quote, or why it cannot be sold. A package's own stay and
 * its partner stays start on the package, and can take a plan of their lodge instead. With Custom dates the stay picks its dates in one calendar;
 * otherwise it has a night count and follows the stay before it.
 */
export function StayRow({
    leg,
    position,
    dates,
    note,
    otherName,
    customDates,
    today,
    lodges,
    companyId,
    packageRoomTypes,
    packageName,
    error,
    priceErrors,
    quote,
    currency,
    roomsNeeded,
    availability,
    canRemove,
    onChange,
    onStayChange,
    onPlan,
    onDates,
    onRemove,
}: {
    leg: PackageLegRow;
    position: number;
    dates: { arrival: string; departure: string };
    note: { overlaps: number | null; gapBefore: string | null } | undefined;
    otherName: (position: number) => string;
    customDates: boolean;
    today: string;
    lodges: Lodge[];
    companyId: string;
    packageRoomTypes: { value: string; label: string }[];
    /** The package this row came from and can be priced in, or null. */
    packageName: string | null;
    error: string | undefined;
    priceErrors: { total?: string; reason?: string };
    quote: StayQuote | undefined;
    currency: App.Data.Property.CurrencyData | null;
    roomsNeeded: number;
    availability: ReturnType<typeof useNightAvailability>;
    canRemove: boolean;
    onChange: (values: Partial<PackageLegRow>) => void;
    onStayChange: (values: Partial<PackageLegRow>) => void;
    /** A plan id, or `PACKAGE_PLAN`. */
    onPlan: (planId: string) => void;
    onDates: (arrival: string, departure: string) => void;
    onRemove: () => void;
}) {
    const lodge = lodges.find((item) => String(item.id) === leg.property_id);
    const [changingPrice, setChangingPrice] = useState(
        (leg.override_total ?? '') !== '',
    );
    const isStay = leg.kind === 'stay';
    const plans = stayPlans(lodge).filter((plan) =>
        planOpenToCompany(plan, companyId),
    );
    const plan = plans.find((item) => String(item.id) === leg.rate_plan_id);
    const fixedNights = isStay ? (plan?.fixedNights ?? null) : null;
    const roomTypes = isStay
        ? stayRoomTypes(lodge, leg.rate_plan_id)
        : packageRoomTypes;
    const freeLabel = (roomTypeId: string): string => {
        if (!lodge) {
            return '';
        }

        const free = availability.freeForStay(
            lodge.code,
            roomTypeId,
            dates.arrival,
            dates.departure,
        );

        return free === null
            ? ''
            : free === 0
              ? ' · Sold out'
              : ` · ${free} free`;
    };
    const soldOut =
        lodge && leg.room_type_id
            ? availability.soldOut(lodge.code, leg.room_type_id, roomsNeeded)
            : new Set<string>();

    return (
        <TableRow>
            <TableCell className="align-top">
                <div className="flex flex-col gap-1">
                    {isStay ? (
                        <SearchableSelect
                            aria-label={`Stay ${position + 1} lodge`}
                            className="w-48"
                            options={lodges.map((item) => ({
                                value: String(item.id),
                                label: item.name,
                            }))}
                            value={leg.property_id}
                            onValueChange={(value) =>
                                onStayChange({
                                    property_id: value,
                                    rate_plan_id: '',
                                })
                            }
                            clearable={false}
                        />
                    ) : (
                        <span className="pt-1.5 font-medium">{leg.name}</span>
                    )}
                    <span>
                        {leg.kind === 'seller' ? (
                            <Badge>Package price</Badge>
                        ) : leg.kind === 'partner' ? (
                            <Badge variant="secondary">Partner · 0.00</Badge>
                        ) : leg.kind === 'hotel' ? (
                            <Badge variant="outline">Itinerary only</Badge>
                        ) : null}
                    </span>
                </div>
                <FieldError>{error}</FieldError>
            </TableCell>
            <TableCell className="align-top">
                <div className="flex flex-col gap-1.5">
                    {customDates ? (
                        <StayRangePicker
                            aria-label={`${leg.name} dates`}
                            arrival={dates.arrival}
                            departure={dates.departure}
                            min={today}
                            soldOut={soldOut}
                            fixedNights={fixedNights}
                            invalid={
                                note?.overlaps !== null &&
                                note?.overlaps !== undefined
                            }
                            onChange={onDates}
                            onMonthShown={(month) =>
                                lodge && availability.ensure(lodge.code, month)
                            }
                        />
                    ) : (
                        <div className="flex items-center gap-2">
                            <Input
                                type="number"
                                min="1"
                                max="30"
                                inputMode="numeric"
                                aria-label={`${leg.name} nights`}
                                className="w-20"
                                disabled={fixedNights !== null}
                                value={leg.nights}
                                onChange={(event) =>
                                    onChange({ nights: event.target.value })
                                }
                            />
                            <span className="flex items-center gap-1 text-sm text-muted-foreground tabular-nums">
                                <DateText date={dates.arrival} /> →
                                <DateText date={dates.departure} />
                            </span>
                        </div>
                    )}
                    {note?.overlaps !== null &&
                        note?.overlaps !== undefined && (
                            <span className="flex items-center gap-1.5 text-sm text-destructive">
                                <TriangleAlert
                                    aria-hidden
                                    className="size-4 shrink-0"
                                />
                                Overlaps {otherName(note.overlaps)}
                            </span>
                        )}
                    {note?.gapBefore && (
                        <span className="text-sm text-muted-foreground">
                            No stay from <DateText date={note.gapBefore} /> to{' '}
                            <DateText date={dates.arrival} />
                        </span>
                    )}
                </div>
            </TableCell>
            <TableCell className="align-top">
                {isStay || (leg.kind !== 'hotel' && plans.length > 0) ? (
                    <SearchableSelect
                        aria-label={`${leg.name} rate plan`}
                        className="w-56"
                        options={[
                            ...(packageName !== null
                                ? [
                                      {
                                          value: PACKAGE_PLAN,
                                          label:
                                              leg.kind === 'seller'
                                                  ? packageName
                                                  : 'Included in package',
                                      },
                                  ]
                                : []),
                            ...plans
                                .filter(
                                    (item) =>
                                        leg.kind !== 'seller' ||
                                        item.name !== packageName,
                                )
                                .map((item) => ({
                                    value: String(item.id),
                                    label: item.name,
                                })),
                        ]}
                        value={isStay ? leg.rate_plan_id : PACKAGE_PLAN}
                        onValueChange={onPlan}
                        clearable={false}
                    />
                ) : (
                    <span className="block pt-1.5 text-sm text-muted-foreground">
                        {leg.kind === 'hotel' ? '—' : 'Package'}
                    </span>
                )}
            </TableCell>
            <TableCell className="align-top">
                {leg.property_id ? (
                    <div className="flex flex-col gap-1">
                        <SearchableSelect
                            aria-label={`${leg.name} room type`}
                            className="w-64"
                            options={roomTypes.map((roomType) => ({
                                ...roomType,
                                label: `${roomType.label}${freeLabel(roomType.value)}`,
                            }))}
                            value={leg.room_type_id}
                            onValueChange={(value) =>
                                onChange({ room_type_id: value })
                            }
                            clearable={false}
                        />
                        {isStay &&
                            (quote?.loading ? (
                                <Spinner />
                            ) : quote?.error ? (
                                <span className="text-sm text-destructive">
                                    {quote.error}
                                </span>
                            ) : quote?.total ? (
                                <span className="flex items-center gap-2 text-sm tabular-nums">
                                    <span
                                        className={
                                            changingPrice &&
                                            (leg.override_total ?? '') !== ''
                                                ? 'text-muted-foreground line-through'
                                                : undefined
                                        }
                                    >
                                        <MoneyText
                                            amount={quote.total}
                                            currency={currency}
                                        />
                                    </span>
                                    <Button
                                        type="button"
                                        variant="link"
                                        size="sm"
                                        className="h-auto p-0"
                                        onClick={() => {
                                            if (changingPrice) {
                                                onChange({
                                                    override_total: '',
                                                    override_reason: '',
                                                });
                                            }

                                            setChangingPrice(!changingPrice);
                                        }}
                                    >
                                        {changingPrice
                                            ? 'Keep price'
                                            : 'Change price'}
                                    </Button>
                                </span>
                            ) : null)}
                        {isStay && changingPrice && (
                            <div className="flex flex-col gap-1.5">
                                <Input
                                    aria-label={`${leg.name} new total`}
                                    placeholder="New total"
                                    inputMode="decimal"
                                    className="w-40"
                                    aria-invalid={!!priceErrors.total}
                                    value={leg.override_total ?? ''}
                                    onChange={(event) =>
                                        onChange({
                                            override_total: event.target.value,
                                        })
                                    }
                                />
                                <FieldError>{priceErrors.total}</FieldError>
                                <Input
                                    aria-label={`${leg.name} reason for the price`}
                                    placeholder="Reason"
                                    className="w-64"
                                    maxLength={500}
                                    aria-invalid={!!priceErrors.reason}
                                    value={leg.override_reason ?? ''}
                                    onChange={(event) =>
                                        onChange({
                                            override_reason: event.target.value,
                                        })
                                    }
                                />
                                <FieldError>{priceErrors.reason}</FieldError>
                            </div>
                        )}
                    </div>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        <Input
                            aria-label="Hotel name"
                            className="w-56"
                            maxLength={150}
                            value={leg.hotel_name}
                            onChange={(event) =>
                                onChange({ hotel_name: event.target.value })
                            }
                        />
                        <Input
                            aria-label="Confirmation number"
                            placeholder="Confirmation no."
                            className="w-40"
                            maxLength={60}
                            value={leg.confirmation_number}
                            onChange={(event) =>
                                onChange({
                                    confirmation_number: event.target.value,
                                })
                            }
                        />
                    </div>
                )}
            </TableCell>
            <TableCell className="align-top">
                {canRemove && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        aria-label={`Remove ${leg.name}`}
                        onClick={onRemove}
                    >
                        <Trash2 />
                    </Button>
                )}
            </TableCell>
        </TableRow>
    );
}
