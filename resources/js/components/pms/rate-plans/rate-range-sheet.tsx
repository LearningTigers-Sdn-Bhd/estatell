import { Link, router } from '@inertiajs/react';
import { AlertCircleIcon } from 'lucide-react';
import { useState } from 'react';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { MoneyInput } from '@/components/pms/money-input';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldGroup,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { bulk } from '@/routes/rates/calendar';
import { save as bulkSave } from '@/routes/rates/calendar/bulk';
import {
    canSaveRange,
    fixedPriceReason,
    nightsIn,
    rangePayload,
} from './rate-range';
import type { RangePage, RangePlan, RateRange } from './rate-range';
import {
    emptyRestrictionChoices,
    restrictionsProblem,
} from './restriction-choices';
import { RestrictionsSection } from './restrictions-section';

export type { RangePlan, RateRange } from './rate-range';

/** The longest range, as in Bulk edit. */
const MAX_DAYS = 731;

/**
 * Change the prices and restrictions of one room type over a date range, for one or more of its rate plans, and save
 * at once through `rates.calendar.bulk.save`. The Timeline opens it from its rate row: a click picks one night, a
 * drag picks several. The rate calendar opens it from a drag. See docs/18-front-desk/07-timeline-editing.md#rate-editing.
 */
export function RateRangeSheet({
    target,
    roomTypeName,
    plansFor,
    today,
    currency,
    reload,
    back,
    onChannelManager = false,
    onClose,
}: {
    target: RateRange | null;
    roomTypeName: string;
    /** The plans that sell the room type, with their price on the given first night. */
    plansFor: (from: string) => RangePlan[];
    today: string;
    currency: App.Data.Property.CurrencyData | null;
    /** The props to reload after a save. */
    reload: string[];
    back: RangePage;
    /** The property is on a channel manager, so a saved rate also goes to the OTAs. */
    onChannelManager?: boolean;
    onClose: () => void;
}) {
    return (
        <Sheet
            open={target !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <SheetContent className="data-[side=right]:sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Edit rates</SheetTitle>
                    <SheetDescription>
                        {roomTypeName}. Save changes these nights straight away.
                    </SheetDescription>
                </SheetHeader>
                {target && (
                    <RangeForm
                        key={`${target.roomTypeId}-${(target.ratePlanIds ?? [target.ratePlanId]).join()}-${target.from}-${target.to}`}
                        target={target}
                        plansFor={plansFor}
                        today={today}
                        currency={currency}
                        reload={reload}
                        back={back}
                        onChannelManager={onChannelManager}
                        onSaved={onClose}
                    />
                )}
            </SheetContent>
        </Sheet>
    );
}

function RangeForm({
    target,
    plansFor,
    today,
    currency,
    reload,
    back,
    onChannelManager,
    onSaved,
}: {
    target: RateRange;
    plansFor: (from: string) => RangePlan[];
    today: string;
    currency: App.Data.Property.CurrencyData | null;
    reload: string[];
    back: RangePage;
    onChannelManager: boolean;
    onSaved: () => void;
}) {
    const [from, setFrom] = useState(target.from);
    const [to, setTo] = useState(target.to);
    const [planIds, setPlanIds] = useState<number[]>(
        target.ratePlanIds ?? [target.ratePlanId],
    );
    const [prices, setPrices] = useState<Record<number, string>>({});
    const [restrictions, setRestrictions] = useState(emptyRestrictionChoices);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);
    const plans = plansFor(from);
    // Kept from the start: the page can reload its plans while the sheet is open.
    const [shownBases] = useState(() =>
        Object.fromEntries(plans.map((plan) => [plan.id, plan.pricingBasis])),
    );
    const picked = planIds
        .map((id) => plans.find((plan) => plan.id === id))
        .filter((plan): plan is RangePlan => plan !== undefined);
    const payload = rangePayload({
        range: { ...target, from, to },
        planIds,
        plans,
        prices,
        shownBases,
        restrictions,
        back,
    });
    const problem = restrictionsProblem(restrictions);
    const nights = nightsIn(from, to);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (!canSaveRange(payload) || problem) {
            return;
        }

        router.put(bulkSave.url(), payload, {
            preserveScroll: true,
            preserveState: true,
            only: reload,
            onStart: () => {
                setProcessing(true);
                setErrors([]);
            },
            onFinish: () => setProcessing(false),
            onSuccess: onSaved,
            // The same message can come for several plans: show it once.
            onError: (failed) => setErrors([...new Set(Object.values(failed))]),
        });
    };

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <FieldGroup className="flex-1 overflow-y-auto px-4">
                <Field>
                    <FieldLabel htmlFor="rate-range-dates">Dates</FieldLabel>
                    <DateRangePicker
                        id="rate-range-dates"
                        from={from}
                        to={to}
                        onChange={(nextFrom, nextTo) => {
                            setFrom(nextFrom);
                            setTo(nextTo);
                        }}
                        min={today}
                        maxDays={MAX_DAYS}
                        months={1}
                        unit="night"
                        placeholder="Pick the nights to price"
                    />
                    <FieldDescription>
                        {nights > 0
                            ? `${nights} ${nights === 1 ? 'night' : 'nights'}, both dates included.`
                            : 'Pick the first and last night.'}
                    </FieldDescription>
                </Field>
                <Field>
                    <FieldLabel htmlFor="rate-range-plans">
                        Rate plans
                    </FieldLabel>
                    <MultiCombobox
                        id="rate-range-plans"
                        name="plans"
                        items={plans.map((plan) => ({
                            value: String(plan.id),
                            label: plan.name,
                            description: fixedPriceReason(plan)
                                ? `${fixedPriceReason(plan)}, restrictions only`
                                : undefined,
                        }))}
                        value={planIds.map(String)}
                        onValueChange={(next) => setPlanIds(next.map(Number))}
                        placeholder="Pick the rate plans"
                        emptyLabel="No matching rate plans."
                    />
                    <FieldDescription>
                        Pick each plan to change, for example your OTA plans.
                    </FieldDescription>
                </Field>
                {picked.length > 0 && (
                    <FieldSet>
                        <FieldLegend>Prices</FieldLegend>
                        <FieldDescription>
                            Every night in the range gets the price. A new price
                            replaces the prices by adults of those nights. Leave
                            a price blank to keep what is saved.
                        </FieldDescription>
                        {picked.map((plan) => (
                            <Field key={plan.id}>
                                <FieldLabel
                                    htmlFor={`rate-range-price-${plan.id}`}
                                >
                                    {plan.name}
                                </FieldLabel>
                                <MoneyInput
                                    id={`rate-range-price-${plan.id}`}
                                    value={
                                        fixedPriceReason(plan)
                                            ? ''
                                            : (prices[plan.id] ?? '')
                                    }
                                    currency={currency}
                                    placeholder={plan.firstPrice ?? undefined}
                                    disabled={fixedPriceReason(plan) !== null}
                                    onChange={(amount) =>
                                        setPrices((current) => ({
                                            ...current,
                                            [plan.id]: amount,
                                        }))
                                    }
                                />
                                {fixedPriceReason(plan) && (
                                    <FieldDescription>
                                        {fixedPriceReason(plan)}. Restrictions
                                        only.
                                    </FieldDescription>
                                )}
                            </Field>
                        ))}
                    </FieldSet>
                )}
                <RestrictionsSection
                    choices={restrictions}
                    onChange={setRestrictions}
                    errors={{}}
                    gridClassName="grid gap-4"
                />
                <Link
                    href={bulk.url(undefined, {
                        query: {
                            plan: planIds[0] ?? target.ratePlanId,
                            from,
                            to,
                        },
                    })}
                    className="pb-4 text-sm text-primary underline-offset-4 hover:underline"
                >
                    Prices by weekday or by adults? Open Bulk edit
                </Link>
            </FieldGroup>
            <SheetFooter>
                {errors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertCircleIcon />
                        <AlertDescription>
                            {errors.map((message) => (
                                <p key={message}>{message}</p>
                            ))}
                        </AlertDescription>
                    </Alert>
                )}
                <SheetClose render={<Button type="button" variant="outline" />}>
                    Cancel
                </SheetClose>
                <Button
                    type="submit"
                    disabled={!canSaveRange(payload) || !!problem || processing}
                    focusableWhenDisabled
                >
                    {processing && <Spinner />}
                    Save
                </Button>
                {onChannelManager && (
                    <p className="text-center text-xs text-muted-foreground">
                        A plan linked to your channel manager also updates on
                        your OTAs within a minute.
                    </p>
                )}
            </SheetFooter>
        </form>
    );
}
