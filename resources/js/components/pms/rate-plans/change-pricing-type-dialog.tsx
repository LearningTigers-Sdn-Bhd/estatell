import { useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { pricingBasisDescriptions } from '@/components/pms/rate-plans/pricing-basis-descriptions';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { update } from '@/routes/settings/rate-plans/pricing-type';

type RatePlan = App.Data.Rates.RatePlanData;

/** What the change removes and what it keeps, by the side of Package it starts and ends on. */
function changeEffect(
    wasPackage: boolean,
    isPackage: boolean,
    toPerRoom: boolean,
): string {
    if (wasPackage && isPackage) {
        return 'Extra guest charges go back to 0. The amounts of the price parts are cleared. The activities and itinerary stay.';
    }

    if (isPackage) {
        return 'Long-stay discounts are removed too, and extra guest charges go back to 0.';
    }

    if (wasPackage) {
        return 'The activities, itinerary, price parts and package rules are removed too, and extra guest charges go back to 0.';
    }

    return toPerRoom
        ? 'Discounts and restrictions stay. A discount that is an amount is now taken once per room, not for each guest, so check it on the Discounts tab.'
        : 'Discounts and restrictions stay. A discount that is an amount is still taken once per room.';
}

/**
 * Changes how a plan that nothing uses yet is priced. A plan that is already a package keeps its nights, so only a new
 * package asks for them. Render it outside other forms: its submit would reach them.
 */
export function ChangePricingTypeDialog({
    ratePlan,
    pricingType,
    open,
    onOpenChange,
}: {
    ratePlan: RatePlan;
    pricingType: App.Data.Rates.RatePlanPricingTypeData;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm<{
        pricing_basis: string;
        package_unit: string;
        fixed_nights: string;
        form?: string;
    }>({
        pricing_basis: ratePlan.pricingBasis,
        package_unit: ratePlan.packageUnit ?? 'per_guest',
        fixed_nights: '2',
    });
    const wasPackage = ratePlan.pricingBasis === 'package';
    const isPackage = form.data.pricing_basis === 'package';
    const changed =
        form.data.pricing_basis !== ratePlan.pricingBasis ||
        (isPackage && form.data.package_unit !== ratePlan.packageUnit);
    const usesChildPrices =
        form.data.pricing_basis === 'per_guest' ||
        (isPackage && form.data.package_unit === 'per_guest');

    const change = (next: boolean) => {
        onOpenChange(next);

        if (!next) {
            form.reset();
            form.clearErrors();
        }
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={change}
            title="Change pricing type"
            description={`How ${ratePlan.name} is priced.`}
            errors={form.errors}
            onSubmit={() =>
                form.put(update.url({ ratePlan: ratePlan.id }), {
                    preserveScroll: true,
                    onSuccess: () => change(false),
                })
            }
            submitLabel="Change pricing type"
            processing={form.processing}
            submitDisabled={!changed}
        >
            <FieldSet data-invalid={!!form.errors.pricing_basis}>
                <FieldLegend variant="label" className="sr-only">
                    Priced
                </FieldLegend>
                <RadioGroup
                    value={form.data.pricing_basis}
                    onValueChange={(value) =>
                        form.setData('pricing_basis', String(value))
                    }
                >
                    {pricingType.options.map((option) => (
                        <FieldLabel
                            key={option.value}
                            htmlFor={`pricing-type-${option.value}`}
                        >
                            <Field
                                orientation="horizontal"
                                data-disabled={option.refusal !== null}
                            >
                                <RadioGroupItem
                                    id={`pricing-type-${option.value}`}
                                    value={option.value}
                                    disabled={option.refusal !== null}
                                />
                                <FieldContent>
                                    <span className="text-sm font-medium">
                                        {option.label}
                                    </span>
                                    <FieldDescription>
                                        {option.refusal ??
                                            pricingBasisDescriptions[
                                                option.value
                                            ]}
                                    </FieldDescription>
                                </FieldContent>
                            </Field>
                        </FieldLabel>
                    ))}
                </RadioGroup>
                <FieldError>{form.errors.pricing_basis}</FieldError>
            </FieldSet>
            {isPackage && (
                <div className="grid gap-4 sm:grid-cols-2">
                    {!wasPackage && (
                        <Field data-invalid={!!form.errors.fixed_nights}>
                            <FieldLabel htmlFor="pricing-type-nights">
                                Nights
                            </FieldLabel>
                            <Input
                                id="pricing-type-nights"
                                type="number"
                                min="1"
                                max="30"
                                inputMode="numeric"
                                value={form.data.fixed_nights}
                                onChange={(event) =>
                                    form.setData(
                                        'fixed_nights',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={!!form.errors.fixed_nights}
                            />
                            <FieldError>{form.errors.fixed_nights}</FieldError>
                        </Field>
                    )}
                    <Field data-invalid={!!form.errors.package_unit}>
                        <FieldLabel htmlFor="pricing-type-unit">
                            Charged
                        </FieldLabel>
                        <EnumSelect
                            id="pricing-type-unit"
                            name="package_unit"
                            options={pricingType.packageUnits}
                            value={form.data.package_unit}
                            onValueChange={(value) =>
                                form.setData('package_unit', value)
                            }
                            aria-invalid={!!form.errors.package_unit}
                        />
                        <FieldError>{form.errors.package_unit}</FieldError>
                    </Field>
                </div>
            )}
            {changed && (
                <Alert>
                    <TriangleAlert />
                    <AlertTitle>This clears the plan&apos;s prices</AlertTitle>
                    <AlertDescription>
                        {changeEffect(
                            wasPackage,
                            isPackage,
                            form.data.pricing_basis === 'per_room',
                        )}
                        {usesChildPrices &&
                            ' Child prices start again: the youngest group free, the others 50%.'}{' '}
                        Set the new prices on the Pricing rules tab.
                    </AlertDescription>
                </Alert>
            )}
        </FormOverlay>
    );
}
