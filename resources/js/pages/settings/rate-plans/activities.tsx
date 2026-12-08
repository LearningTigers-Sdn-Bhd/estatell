import { Head } from '@inertiajs/react';
import { EmptyState } from '@/components/pms/empty-state';
import { ActivitiesForm } from '@/components/pms/rate-plans/activities-form';
import {
    RatePlanShell,
    ratePlanBreadcrumbs,
} from '@/components/pms/rate-plans/rate-plan-shell';

type RatePlan = App.Data.Rates.RatePlanData;

export default function RatePlanActivities({
    ratePlan,
    facilitiesEnabled,
    activities,
    facilities,
}: {
    ratePlan: RatePlan;
    facilitiesEnabled: boolean;
    activities: App.Data.Rates.RatePlanActivityData[];
    facilities: App.Data.Rates.RatePlanActivityFacilityData[];
}) {
    return (
        <>
            <Head title={`${ratePlan.name} activities`} />
            <RatePlanShell
                ratePlan={ratePlan}
                activeTab="activities"
                panelWidth="full"
            >
                {facilitiesEnabled ? (
                    <ActivitiesForm
                        // A save gives new days their ids: start again from the saved rows.
                        key={activities.map((activity) => activity.id).join()}
                        ratePlan={ratePlan}
                        activities={activities}
                        facilities={facilities}
                    />
                ) : (
                    <EmptyState
                        title="Activities are off"
                        description="Activities and tours are not turned on for this property. Ask your estatell contact to turn them on."
                    />
                )}
            </RatePlanShell>
        </>
    );
}

RatePlanActivities.layout = (
    props: Parameters<typeof ratePlanBreadcrumbs>[0],
) => ({
    breadcrumbs: ratePlanBreadcrumbs(props, 'activities'),
});
