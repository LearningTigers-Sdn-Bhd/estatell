import { Head } from '@inertiajs/react';
import { ItineraryForm } from '@/components/pms/rate-plans/itinerary-form';
import {
    RatePlanShell,
    ratePlanBreadcrumbs,
} from '@/components/pms/rate-plans/rate-plan-shell';

type RatePlan = App.Data.Rates.RatePlanData;

export default function RatePlanItinerary({
    ratePlan,
    legs,
    lodges,
}: {
    ratePlan: RatePlan;
    legs: App.Data.Rates.RatePlanPackageLegData[];
    lodges: App.Data.Rates.PackageLodgeOptionData[];
}) {
    return (
        <>
            <Head title={`${ratePlan.name} itinerary`} />
            <RatePlanShell
                ratePlan={ratePlan}
                activeTab="itinerary"
                panelWidth="full"
            >
                <ItineraryForm
                    ratePlan={ratePlan}
                    legs={legs}
                    lodges={lodges}
                />
            </RatePlanShell>
        </>
    );
}

RatePlanItinerary.layout = (
    props: Parameters<typeof ratePlanBreadcrumbs>[0],
) => ({
    breadcrumbs: ratePlanBreadcrumbs(props, 'itinerary'),
});
