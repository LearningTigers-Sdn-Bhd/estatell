import { Head } from '@inertiajs/react';
import { useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { ChangePricingTypeDialog } from '@/components/pms/rate-plans/change-pricing-type-dialog';
import { DetailsForm } from '@/components/pms/rate-plans/details-form';
import {
    RatePlanShell,
    ratePlanBreadcrumbs,
} from '@/components/pms/rate-plans/rate-plan-shell';

type RatePlan = App.Data.Rates.RatePlanData;

export default function RatePlanEdit({
    ratePlan,
    pricingType,
    currency,
    nightsLockedReason,
    groupRateOptions,
    onlineBooking,
    extraNightOptions,
    dropOutPricings,
    tourFacilityOptions,
}: {
    ratePlan: RatePlan;
    pricingType: App.Data.Rates.RatePlanPricingTypeData;
    currency: App.Data.Property.CurrencyData;
    nightsLockedReason: string | null;
    groupRateOptions: EnumOption[];
    onlineBooking: boolean;
    extraNightOptions: EnumOption[];
    dropOutPricings: EnumOption[];
    tourFacilityOptions: EnumOption[];
}) {
    const [changingPricing, setChangingPricing] = useState(false);
    // A new pricing type has other fields, so both forms start again from the saved values.
    const formKey = `${ratePlan.id}-${ratePlan.pricingBasis}-${ratePlan.packageUnit}`;

    return (
        <>
            <Head title={ratePlan.name} />
            <RatePlanShell ratePlan={ratePlan} activeTab="details">
                <DetailsForm
                    key={formKey}
                    ratePlan={ratePlan}
                    pricingType={pricingType}
                    onChangePricingType={() => setChangingPricing(true)}
                    currency={currency}
                    nightsLockedReason={nightsLockedReason}
                    groupRateOptions={groupRateOptions}
                    onlineBooking={onlineBooking}
                    extraNightOptions={extraNightOptions}
                    dropOutPricings={dropOutPricings}
                    tourFacilityOptions={tourFacilityOptions}
                />
            </RatePlanShell>
            <ChangePricingTypeDialog
                key={`dialog-${formKey}`}
                ratePlan={ratePlan}
                pricingType={pricingType}
                open={changingPricing}
                onOpenChange={setChangingPricing}
            />
        </>
    );
}

RatePlanEdit.layout = (props: Parameters<typeof ratePlanBreadcrumbs>[0]) => ({
    breadcrumbs: ratePlanBreadcrumbs(props, 'details'),
});
