import { useForm, usePage } from '@inertiajs/react';
import { Gauge, PartyPopper, Plus, Trash2, TrendingUp } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { MultiSelectWithAll } from '@/components/pms/multi-select-with-all';
import { PageHeader } from '@/components/pms/page-header';
import { toHolidayRows } from '@/components/pms/rate-calendar/dynamic-holidays';
import type { HolidayRow } from '@/components/pms/rate-calendar/dynamic-holidays';
import { DynamicRatesDemo } from '@/components/pms/rate-calendar/dynamic-rates-demo';
import {
    EXAMPLE_TIERS,
    tierRange,
    toRows,
} from '@/components/pms/rate-calendar/dynamic-tiers';
import type { TierRow } from '@/components/pms/rate-calendar/dynamic-tiers';
import { HolidayRates } from '@/components/pms/rate-calendar/holiday-rates';
import {
    keyOf,
    NightPreview,
} from '@/components/pms/rate-calendar/night-preview';
import { PercentInput } from '@/components/pms/rate-calendar/percent-input';
import { TierScale } from '@/components/pms/rate-calendar/tier-scale';
import { SaveBar } from '@/components/pms/save-bar';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { update } from '@/routes/rates/dynamic';

type Choice = App.Data.Rates.DynamicRateChoiceData;

export type DynamicRatesProps = {
    dynamicRates: App.Data.Rates.DynamicRatesData;
    ratePlans: Choice[];
    roomTypes: Choice[];
    /** None while Holidays and events is off for the property. */
    calendars: App.Data.Rates.DynamicRateCalendarData[];
    /** The next nights, tonight first. */
    nights: App.Data.Rates.DynamicRateNightData[];
    prices: App.Data.Rates.DynamicRatePricesData[];
    currency: App.Data.Property.CurrencyData;
};

/** What changes the rate. Named like the form field, so an error finds its tab. */
type RateTab = 'tiers' | 'holidays';

const MAX_TIERS = 10;

/** The error of a list or of one of its items, which the server names `key.N`. */
function listError(
    errors: Record<string, string | undefined>,
    key: string,
): string | undefined {
    return (
        errors[key] ??
        Object.entries(errors).find(([name]) => name.startsWith(`${key}.`))?.[1]
    );
}

/** The switch, the occupancy tiers, the holidays, and the plans and room types they count for. Saved together. */
export function DynamicRatesForm({
    dynamicRates,
    ratePlans,
    roomTypes,
    calendars,
    nights,
    prices,
    currency,
}: DynamicRatesProps) {
    const { marketCalendarOn } = usePage().props;
    const form = useForm<{
        enabled: boolean;
        tiers: TierRow[];
        holidays: HolidayRow[];
        rate_plan_ids: number[];
        room_type_ids: number[];
    }>({
        enabled: dynamicRates.enabled,
        tiers: toRows(dynamicRates.tiers),
        holidays: toHolidayRows(dynamicRates.holidays),
        rate_plan_ids: dynamicRates.ratePlanIds,
        room_type_ids: dynamicRates.roomTypeIds,
    });
    const guard = useUnsavedChanges(form.isDirty);
    const errors = form.errors as Record<string, string | undefined>;
    const rows = form.data.tiers;
    const planError = listError(errors, 'rate_plan_ids');
    const roomTypeError = listError(errors, 'room_type_ids');

    const [tab, setTab] = useState<RateTab>('tiers');
    const [picked, setPicked] = useState('');
    const previews = prices.filter(
        (option) =>
            form.data.rate_plan_ids.includes(option.ratePlanId) &&
            form.data.room_type_ids.includes(option.roomTypeId),
    );
    const shown =
        previews.find((option) => keyOf(option) === picked) ?? previews[0];
    const shownRoomType = roomTypes.find(
        (roomType) => roomType.id === shown?.roomTypeId,
    );

    const setRow = (index: number, values: Partial<TierRow>) =>
        form.setData(
            'tiers',
            rows.map((row, position) =>
                position === index ? { ...row, ...values } : row,
            ),
        );

    const save = (onSaved?: () => void) => {
        form.put(update.url(), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.setDefaults();
                onSaved?.();
            },
            onError: (failed) => {
                const other = tab === 'tiers' ? 'holidays' : 'tiers';

                if (!listError(failed, tab) && listError(failed, other)) {
                    setTab(other);
                }
            },
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        save();
    };

    const setTiers = (tiers: TierRow[]) => form.setData('tiers', tiers);

    const addButton = (
        <Button
            type="button"
            variant="outline"
            disabled={rows.length >= MAX_TIERS}
            onClick={() =>
                setTiers([...rows, { occupancy_from: '', percent: '' }])
            }
        >
            <Plus data-icon="inline-start" />
            Add tier
        </Button>
    );

    return (
        <form onSubmit={submit} className="flex flex-col gap-6 pb-20">
            <PageHeader
                title="Dynamic rates"
                badge={<DynamicRatesDemo holidays={marketCalendarOn} />}
                description={`Raise or lower room rates as each room type fills up${marketCalendarOn ? ', and on holidays and events' : ''}. Your saved rates never change.`}
                actions={
                    <label className="flex cursor-pointer items-center gap-3 rounded-lg border bg-card py-2 pr-3 pl-4 text-sm font-medium">
                        <span aria-hidden>
                            {form.data.enabled ? 'On' : 'Off'}
                        </span>
                        <Switch
                            aria-label="Dynamic rates"
                            checked={form.data.enabled}
                            onCheckedChange={(enabled) =>
                                form.setData('enabled', enabled)
                            }
                        />
                    </label>
                }
            />
            <NightPreview
                nights={nights}
                prices={previews}
                shown={shown}
                onShow={setPicked}
                rows={rows}
                holidays={form.data.holidays}
                calendars={calendars}
                on={form.data.enabled}
                currency={currency.code}
            />
            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_24rem]">
                <Tabs
                    value={tab}
                    onValueChange={(value) => setTab(value as RateTab)}
                    className="min-w-0 gap-0 rounded-xl border bg-card"
                >
                    {marketCalendarOn && (
                        <TabsList
                            variant="line"
                            aria-label="What changes the rate"
                            className="w-full border-b group-data-horizontal/tabs:h-12 sm:px-2 max-sm:[&_svg]:hidden"
                        >
                            <TabsTrigger
                                value="tiers"
                                className={
                                    listError(errors, 'tiers') &&
                                    'text-destructive'
                                }
                            >
                                <Gauge data-icon="inline-start" />
                                By occupancy
                                {rows.length > 0 && (
                                    <Badge variant="secondary">
                                        {rows.length}
                                    </Badge>
                                )}
                            </TabsTrigger>
                            <TabsTrigger
                                value="holidays"
                                className={
                                    listError(errors, 'holidays') &&
                                    'text-destructive'
                                }
                            >
                                <PartyPopper data-icon="inline-start" />
                                Holidays and events
                                {form.data.holidays.length > 0 && (
                                    <Badge variant="secondary">
                                        {form.data.holidays.length}
                                    </Badge>
                                )}
                            </TabsTrigger>
                        </TabsList>
                    )}
                    <TabsContent value="tiers">
                        <div className="flex flex-wrap items-start justify-between gap-3 p-5">
                            <div className="flex min-w-52 flex-1 flex-col gap-1">
                                <h2 className="text-base font-medium">
                                    Rate by occupancy
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Each room type follows its own occupancy,
                                    night by night.
                                    {rows.length > 0 &&
                                        shownRoomType &&
                                        ` The dashed line is ${shownRoomType.label} tonight.`}
                                </p>
                            </div>
                            {rows.length > 0 && addButton}
                        </div>
                        {rows.length === 0 ? (
                            <div className="border-t">
                                <EmptyState
                                    icon={TrendingUp}
                                    title="No tiers yet"
                                    description="Start from an example: 10% less when quiet, 15% more from 70% occupancy and 30% more from 90%."
                                    action={
                                        <div className="flex flex-wrap justify-center gap-2">
                                            <Button
                                                type="button"
                                                onClick={() =>
                                                    setTiers(EXAMPLE_TIERS)
                                                }
                                            >
                                                Use the example
                                            </Button>
                                            {addButton}
                                        </div>
                                    }
                                />
                            </div>
                        ) : (
                            <>
                                <div className="px-5 pb-5">
                                    <TierScale
                                        rows={rows}
                                        on={form.data.enabled}
                                        tonight={
                                            shown &&
                                            nights[0]?.occupancy[
                                                shown.roomTypeId
                                            ]
                                        }
                                    />
                                </div>
                                <ul className="divide-y border-t">
                                    {rows.map((row, index) => (
                                        <TierFields
                                            key={index}
                                            row={row}
                                            number={index + 1}
                                            range={tierRange(rows, index)}
                                            fromError={
                                                errors[
                                                    `tiers.${index}.occupancy_from`
                                                ]
                                            }
                                            percentError={
                                                errors[`tiers.${index}.percent`]
                                            }
                                            onChange={(values) =>
                                                setRow(index, values)
                                            }
                                            onRemove={() =>
                                                setTiers(
                                                    rows.filter(
                                                        (_, position) =>
                                                            position !== index,
                                                    ),
                                                )
                                            }
                                        />
                                    ))}
                                </ul>
                            </>
                        )}
                        {errors.tiers && (
                            <FieldError className="border-t px-5 py-3">
                                {errors.tiers}
                            </FieldError>
                        )}
                        <div className="flex flex-col gap-1 border-t px-5 py-4 text-sm text-muted-foreground">
                            <h3 className="font-medium text-foreground">
                                How occupancy is counted
                            </h3>
                            <p>
                                Booked rooms out of the rooms on sale, for each
                                room type on its own. If 7 of 10 rooms of a type
                                are booked for a night, that type is at 70%.
                            </p>
                            <p>Dorms count beds. Blocked rooms are left out.</p>
                        </div>
                    </TabsContent>
                    {marketCalendarOn && (
                        <TabsContent value="holidays">
                            <HolidayRates
                                rows={form.data.holidays}
                                calendars={calendars}
                                errors={errors}
                                onChange={(holidays) =>
                                    form.setData('holidays', holidays)
                                }
                            />
                        </TabsContent>
                    )}
                </Tabs>
                <section className="flex min-w-0 flex-col gap-5 rounded-xl border bg-card p-5">
                    <h2 className="text-base font-medium">Applies to</h2>
                    <Field data-invalid={!!planError}>
                        <FieldLabel htmlFor="dynamic-rate-plans">
                            Rate plans
                        </FieldLabel>
                        <MultiSelectWithAll
                            id="dynamic-rate-plans"
                            name="rate_plan_ids"
                            choices={ratePlans}
                            value={form.data.rate_plan_ids}
                            onValueChange={(ids) =>
                                form.setData('rate_plan_ids', ids)
                            }
                            allLabel="All rate plans"
                            placeholder="Pick rate plans"
                            emptyLabel="No matching rate plans."
                            invalid={!!planError}
                        />
                        <FieldError>{planError}</FieldError>
                    </Field>
                    <Field data-invalid={!!roomTypeError}>
                        <FieldLabel htmlFor="dynamic-room-types">
                            Room types
                        </FieldLabel>
                        <MultiSelectWithAll
                            id="dynamic-room-types"
                            name="room_type_ids"
                            choices={roomTypes}
                            value={form.data.room_type_ids}
                            onValueChange={(ids) =>
                                form.setData('room_type_ids', ids)
                            }
                            allLabel="All room types"
                            placeholder="Pick room types"
                            emptyLabel="No matching room types."
                            invalid={!!roomTypeError}
                        />
                        <FieldError>{roomTypeError}</FieldError>
                    </Field>
                    <div className="flex flex-col gap-1 border-t pt-4 text-sm text-muted-foreground">
                        <h3 className="font-medium text-foreground">
                            Plans you cannot pick
                        </h3>
                        <ul className="flex list-disc flex-col gap-1 pl-4">
                            <li>
                                Packages, day use and complimentary plans keep
                                their price.
                            </li>
                            <li>
                                Plans that follow another plan change when that
                                plan changes.
                            </li>
                        </ul>
                        <p className="pt-2">
                            Bookings already made keep their price.
                        </p>
                    </div>
                </section>
            </div>
            {form.isDirty && (
                <SaveBar
                    name="Dynamic rates"
                    processing={form.processing}
                    onDiscard={() => {
                        form.reset();
                        form.clearErrors();
                    }}
                    saveButton={
                        <Button
                            type="submit"
                            disabled={form.processing}
                            focusableWhenDisabled
                        >
                            {form.processing && (
                                <Spinner data-icon="inline-start" />
                            )}
                            Save
                        </Button>
                    }
                />
            )}
            <UnsavedChangesDialog
                guard={guard}
                name="Dynamic rates"
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </form>
    );
}

/** One tier: the occupancy it starts at and a signed percent, with buttons that step it by 5. */
function TierFields({
    row,
    number,
    range,
    fromError,
    percentError,
    onChange,
    onRemove,
}: {
    row: TierRow;
    number: number;
    range: string | null;
    fromError: string | undefined;
    percentError: string | undefined;
    onChange: (values: Partial<TierRow>) => void;
    onRemove: () => void;
}) {
    return (
        <li className="flex items-start gap-3 px-5 py-3">
            <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <div className="flex items-center gap-2">
                        <span className="whitespace-nowrap text-muted-foreground">
                            When occupancy is
                        </span>
                        <InputGroup className="w-22">
                            <InputGroupInput
                                aria-label={`Occupancy from, tier ${number}`}
                                type="number"
                                min="0"
                                max="100"
                                inputMode="numeric"
                                placeholder="70"
                                value={row.occupancy_from}
                                onChange={(event) =>
                                    onChange({
                                        occupancy_from: event.target.value,
                                    })
                                }
                                aria-invalid={!!fromError}
                            />
                            <InputGroupAddon align="inline-end">
                                %
                            </InputGroupAddon>
                        </InputGroup>
                    </div>
                    <span className="whitespace-nowrap text-muted-foreground">
                        or more, change the rate
                    </span>
                    <PercentInput
                        name={`tier ${number}`}
                        value={row.percent}
                        onChange={(percent) => onChange({ percent })}
                        invalid={!!percentError}
                    />
                    {range && (
                        <span className="text-muted-foreground tabular-nums sm:ml-auto">
                            {range}
                        </span>
                    )}
                </div>
                <FieldError>{fromError}</FieldError>
                <FieldError>{percentError}</FieldError>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Remove tier ${number}`}
                onClick={onRemove}
            >
                <Trash2 />
            </Button>
        </li>
    );
}
