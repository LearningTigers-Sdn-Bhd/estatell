import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/pms/page-header';
import {
    ActivitySettingsTabs,
    activitySettingsTabs,
} from '@/components/pms/settings/activity-settings-tabs';
import { withTabCrumb } from '@/components/pms/tab-links';
import {
    facilityKindCopy,
    facilityKindRoutes,
    type FacilityKind,
} from '@/components/pms/settings/facility-kind';
import {
    FacilitySheet,
    facilityValues,
} from '@/components/pms/settings/facility-sheet';
import type {
    BookedByOption,
    RateBasesByBookedBy,
} from '@/components/pms/settings/facility-details-form';
import { FacilityTable } from '@/components/pms/settings/facility-table';
import { Button } from '@/components/ui/button';
import { toast } from '@/components/ui/toast';

type Facility = App.Data.Facilities.FacilityData;

/**
 * Settings › Activities or Settings › Facilities, by `kind`. Activities has the Guides and Boats tabs.
 */
export default function FacilitiesIndex({
    kind,
    facilities,
    bookedByOptions,
    rateBases,
    currency,
    hasLandTransfers,
}: {
    kind: FacilityKind;
    facilities: Facility[];
    bookedByOptions: BookedByOption[];
    rateBases: RateBasesByBookedBy;
    currency: App.Data.Property.CurrencyData | null;
    hasLandTransfers: boolean;
}) {
    const [adding, setAdding] = useState(false);
    const copy = facilityKindCopy[kind];
    const { reorder, update } = facilityKindRoutes(kind);
    const [busyIds, setBusyIds] = useState<Set<number>>(new Set());

    const setBusy = (id: number, busy: boolean) =>
        setBusyIds((current) => {
            const next = new Set(current);

            if (busy) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });

    /** Moves among the available rows of this kind only; unavailable ones stay after them, as on Charge items. */
    const move = (from: number, to: number) => {
        const order = facilities
            .filter((facility) => facility.active)
            .map((facility) => facility.id);
        order.splice(to, 0, ...order.splice(from, 1));

        router
            .optimistic<{ facilities: Facility[] }>((props) => ({
                facilities: [
                    ...order
                        .map((id) =>
                            props.facilities.find((item) => item.id === id),
                        )
                        .filter((item): item is Facility => item !== undefined),
                    ...props.facilities.filter((item) => !item.active),
                ],
            }))
            .put(reorder.url(), { order }, { preserveScroll: true });
    };

    const toggleActive = (facility: Facility, active: boolean) => {
        router
            .optimistic<{ facilities: Facility[] }>((props) => ({
                facilities: props.facilities.map((item) =>
                    item.id === facility.id ? { ...item, active } : item,
                ),
            }))
            .put(
                update.url({ facility: facility.id }),
                { ...facilityValues(facility), active },
                {
                    preserveScroll: true,
                    onStart: () => setBusy(facility.id, true),
                    onFinish: () => setBusy(facility.id, false),
                    onError: (errors) =>
                        toast.add({
                            title:
                                Object.values(errors)[0] ??
                                'The change could not be saved.',
                            type: 'error',
                        }),
                },
            );
    };

    const table = (
        <FacilityTable
            kind={kind}
            facilities={facilities}
            currency={currency}
            busyIds={busyIds}
            onMove={move}
            onToggleActive={toggleActive}
        />
    );

    return (
        <>
            <Head title={copy.title} />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title={copy.title}
                    description={copy.description}
                    actions={
                        <Button onClick={() => setAdding(true)}>
                            <Plus data-icon="inline-start" />
                            {copy.addLabel}
                        </Button>
                    }
                />

                {kind === 'activity' ? (
                    <ActivitySettingsTabs activeTab="activities">
                        {table}
                    </ActivitySettingsTabs>
                ) : (
                    table
                )}
            </div>

            <FacilitySheet
                kind={kind}
                open={adding}
                onOpenChange={setAdding}
                bookedByOptions={bookedByOptions}
                rateBases={rateBases}
                currency={currency}
                hasLandTransfers={hasLandTransfers}
            />
        </>
    );
}

FacilitiesIndex.layout = (props: { kind: FacilityKind }) => {
    const crumbs = [
        {
            title: facilityKindCopy[props.kind].title,
            href: facilityKindRoutes(props.kind).index(),
        },
    ];

    return {
        breadcrumbs:
            props.kind === 'activity'
                ? withTabCrumb(crumbs, activitySettingsTabs(), 'activities')
                : crumbs,
    };
};
