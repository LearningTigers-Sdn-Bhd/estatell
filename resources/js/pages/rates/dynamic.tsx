import { Head } from '@inertiajs/react';
import { DynamicRatesForm } from '@/components/pms/rate-calendar/dynamic-rates-form';
import type { DynamicRatesProps } from '@/components/pms/rate-calendar/dynamic-rates-form';
import { RateTabs, rateTabs } from '@/components/pms/rate-calendar/rate-tabs';
import type { RateFeatures } from '@/components/pms/rate-calendar/rate-tabs';
import { withTabCrumb } from '@/components/pms/tab-links';
import { calendar } from '@/routes/rates';
import { bulk } from '@/routes/rates/calendar';

export default function DynamicRates(props: DynamicRatesProps) {
    return (
        <div className="flex flex-1 flex-col pt-4">
            <Head title="Dynamic rates" />
            <RateTabs
                activeTab="dynamic"
                calendarHref={calendar()}
                bulkHref={bulk()}
                canManage
                className="[&>:has([role=tablist])]:px-4"
                contentClassName="p-4"
            >
                <DynamicRatesForm {...props} />
            </RateTabs>
        </div>
    );
}

DynamicRates.layout = (props: RateFeatures) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Rate calendar', href: calendar() }],
        rateTabs(calendar(), bulk(), true, props),
        'dynamic',
    ),
});
