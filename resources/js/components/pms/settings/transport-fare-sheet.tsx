import { useForm } from '@inertiajs/react';
import type { Page } from '@inertiajs/core';
import { useState } from 'react';
import { ChargeItemChildrenField } from '@/components/pms/charge-item-children-field';
import { ChargeItemTaxesField } from '@/components/pms/charge-item-taxes-field';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Checkbox } from '@/components/ui/checkbox';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Input } from '@/components/ui/input';
import { suggestCode } from '@/lib/charge-code';
import { store, update } from '@/routes/settings/transportation/fares';

type Fare = App.Data.Transportation.TransportFareRowData;
type AgeGroup = App.Data.Transportation.TransportFareAgeGroupData;
type Tax = App.Data.Catalogues.ChargeItemTaxData;
type Option = { value: string; label: string };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The fare being edited, or null to add one. */
    fare: Fare | null;
    ageGroups: AgeGroup[];
    taxes: Tax[];
    pricings: Option[];
    /** Per guest and once per trip. */
    units: Option[];
    currency: App.Data.Property.CurrencyData;
    /**
     * Opened from a route's price field: the field's unit (no unit picker), the field and route it is for, and the
     * name to start from. A new fare is not edited from there.
     */
    from?: { unit: string; title: string; name: string };
    /** Called with the new fare's id after an add. */
    onAdded?: (fareId: number) => void;
};

type ChildPriceValues = {
    property_age_group_id: number;
    pricing: string;
    value: string;
};

type FormData = {
    name: string;
    code: string;
    charging_unit: string;
    default_amount: string;
    allow_override: boolean;
    tax_ids: string[];
    child_prices: ChildPriceValues[];
};

function toFormData(
    fare: Fare | null,
    ageGroups: AgeGroup[],
    from?: Props['from'],
): FormData {
    if (fare === null) {
        return {
            name: from?.name ?? '',
            code: from ? suggestCode(from.name) : '',
            charging_unit: from?.unit ?? 'per_guest',
            default_amount: '',
            allow_override: true,
            tax_ids: [],
            // A new fare starts as a percentage of its adult price, the default of a priced charge item.
            child_prices: ageGroups.map((group) => ({
                property_age_group_id: group.ageGroupId,
                pricing: 'percent',
                value: '100',
            })),
        };
    }

    return {
        name: fare.name,
        code: fare.code,
        charging_unit: fare.chargingUnit,
        default_amount: fare.amount ?? '',
        allow_override: fare.allowOverride,
        tax_ids: fare.taxes.map((tax) => String(tax.id)),
        child_prices: fare.childPrices.map((price) => ({
            property_age_group_id: price.ageGroupId,
            pricing: price.pricing as string,
            value: price.value ?? '',
        })),
    };
}

function Section({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="flex flex-col gap-4">
            <h3 className="text-sm font-medium">{title}</h3>
            {children}
        </section>
    );
}

function TransportFareForm({
    open,
    onOpenChange,
    fare,
    ageGroups,
    taxes,
    pricings,
    units,
    currency,
    from,
    onAdded,
}: Props) {
    const form = useForm<FormData>(toFormData(fare, ageGroups, from));
    const errors = form.errors as Record<string, string | undefined>;
    const [codeEdited, setCodeEdited] = useState(false);
    const isNew = fare === null;
    const groups = fare ? fare.childPrices : ageGroups;
    const perGuest = form.data.charging_unit === 'per_guest';

    const setName = (name: string) => {
        form.setData((data) => ({
            ...data,
            name,
            code: isNew && !codeEdited ? suggestCode(name) : data.code,
        }));
    };

    const setChildPrice = (
        index: number,
        values: { pricing?: string; value?: string },
    ) => {
        form.setData(
            'child_prices',
            form.data.child_prices.map((price, position) =>
                position === index ? { ...price, ...values } : price,
            ),
        );
    };

    const submit = () => {
        // Keep the page's state: a route page keeps its unsaved fields while a fare is added from it.
        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page: Page) => {
                onOpenChange(false);

                const fareId = (
                    page.flash as { fareAdded?: number } | undefined
                )?.fareAdded;

                if (!fare && fareId) {
                    onAdded?.(fareId);
                }
            },
        };

        if (fare) {
            form.put(update.url({ chargeItem: fare.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <FormOverlay
            variant="sheet"
            size="lg"
            open={open}
            onOpenChange={onOpenChange}
            title={
                fare
                    ? `Edit fare · ${fare.name}`
                    : from
                      ? 'New fare'
                      : 'Add fare'
            }
            description={
                from?.title ?? 'The one-way price of a trip in or out.'
            }
            errors={form.errors}
            dirty={form.isDirty}
            discardTitle="Discard this fare?"
            onSubmit={submit}
            submitLabel={fare ? 'Save fare' : 'Add fare'}
            processing={form.processing}
        >
            <FieldGroup>
                <Section title="Details">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field data-invalid={!!errors.name}>
                            <FieldLabel htmlFor="transport-fare-name">
                                Name
                            </FieldLabel>
                            <Input
                                id="transport-fare-name"
                                maxLength={100}
                                value={form.data.name}
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                                aria-invalid={!!errors.name}
                            />
                            <FieldError>{errors.name}</FieldError>
                        </Field>
                        <Field data-invalid={!!errors.code}>
                            <FieldLabel htmlFor="transport-fare-code">
                                Code
                            </FieldLabel>
                            <Input
                                id="transport-fare-code"
                                maxLength={20}
                                value={form.data.code}
                                onChange={(event) => {
                                    setCodeEdited(true);
                                    form.setData(
                                        'code',
                                        event.target.value.toUpperCase(),
                                    );
                                }}
                                disabled={!isNew}
                                aria-invalid={!!errors.code}
                            />
                            <FieldDescription>
                                {isNew
                                    ? 'Used in reports and accounting exports.'
                                    : 'Set when the fare is added. Change it on the charge item page.'}
                            </FieldDescription>
                            <FieldError>{errors.code}</FieldError>
                        </Field>
                    </div>
                </Section>

                <Section
                    title={
                        from
                            ? `Price · ${perGuest ? 'one way, per guest' : 'once per trip'}`
                            : 'Price · one way'
                    }
                >
                    {!from && (
                        <Field data-invalid={!!errors.charging_unit}>
                            <FieldLabel htmlFor="transport-fare-unit">
                                Charged
                            </FieldLabel>
                            <EnumSelect
                                id="transport-fare-unit"
                                className="sm:max-w-60"
                                options={units}
                                value={form.data.charging_unit}
                                onValueChange={(value) =>
                                    form.setData('charging_unit', value)
                                }
                                aria-invalid={!!errors.charging_unit}
                            />
                            <FieldDescription>
                                Per guest for a shared van or a scheduled boat.
                                Once per trip for a private vehicle or a
                                charter.
                            </FieldDescription>
                            <FieldError>{errors.charging_unit}</FieldError>
                        </Field>
                    )}
                    <Field data-invalid={!!errors.default_amount}>
                        <FieldLabel htmlFor="transport-fare-amount">
                            {perGuest ? 'Adult' : 'Price'}
                        </FieldLabel>
                        <InputGroup className="sm:max-w-60">
                            <InputGroupAddon>{currency.code}</InputGroupAddon>
                            <InputGroupInput
                                id="transport-fare-amount"
                                placeholder="0.00"
                                type="number"
                                min="0.01"
                                max="9999999999.99"
                                step="0.01"
                                inputMode="decimal"
                                value={form.data.default_amount}
                                onChange={(event) =>
                                    form.setData(
                                        'default_amount',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={!!errors.default_amount}
                            />
                        </InputGroup>
                        <FieldError>{errors.default_amount}</FieldError>
                    </Field>
                    <Field orientation="horizontal">
                        <Checkbox
                            id="transport-fare-override"
                            checked={form.data.allow_override}
                            onCheckedChange={(checked) =>
                                form.setData('allow_override', checked)
                            }
                        />
                        <FieldContent>
                            <FieldLabel htmlFor="transport-fare-override">
                                Allow another amount when charging
                            </FieldLabel>
                        </FieldContent>
                    </Field>
                </Section>

                {perGuest && (
                    <Section title="Children">
                        <ChargeItemChildrenField
                            groups={groups}
                            rows={form.data.child_prices}
                            pricings={pricings}
                            currency={currency}
                            errors={errors}
                            enteredWhenCharging={false}
                            onChange={setChildPrice}
                        />
                    </Section>
                )}

                <Section title="Taxes">
                    <ChargeItemTaxesField
                        taxes={taxes}
                        currency={currency}
                        value={form.data.tax_ids}
                        onValueChange={(value) =>
                            form.setData('tax_ids', value)
                        }
                        error={errors.tax_ids}
                    />
                </Section>

                <FieldDescription>
                    New prices apply to new trips. Booked trips keep their
                    price.
                </FieldDescription>
            </FieldGroup>
        </FormOverlay>
    );
}

/**
 * Adds or edits one fare. Keyed on each opening, so it always starts from the fare it was opened for.
 */
export function TransportFareSheet(props: Props) {
    return <TransportFareForm key={useFreshOnOpen(props.open)} {...props} />;
}
