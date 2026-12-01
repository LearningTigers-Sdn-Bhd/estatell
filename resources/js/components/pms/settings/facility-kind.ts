import { MapIcon, Tent } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    index as activitiesIndex,
    kind as activitiesKind,
    reorder as activitiesReorder,
    show as activitiesShow,
    store as activitiesStore,
    update as activitiesUpdate,
} from '@/routes/settings/activities';
import {
    destroy as activitySessionsDestroy,
    index as activitySessionsIndex,
    store as activitySessionsStore,
    update as activitySessionsUpdate,
} from '@/routes/settings/activities/sessions';
import {
    index as facilitiesIndex,
    kind as facilitiesKind,
    reorder as facilitiesReorder,
    show as facilitiesShow,
    store as facilitiesStore,
    update as facilitiesUpdate,
} from '@/routes/settings/facilities';
import {
    destroy as facilitySessionsDestroy,
    index as facilitySessionsIndex,
    store as facilitySessionsStore,
    update as facilitySessionsUpdate,
} from '@/routes/settings/facilities/sessions';

export type FacilityKind = App.Enums.FacilityKind;

/**
 * Settings › Activities and Settings › Facilities share their pages. These are the routes of the page that lists the
 * kind. See docs/33-facilities/07-activities.md#settings--activities.
 */
export function facilityKindRoutes(kind: FacilityKind) {
    return kind === 'activity'
        ? {
              index: activitiesIndex,
              store: activitiesStore,
              reorder: activitiesReorder,
              show: activitiesShow,
              update: activitiesUpdate,
              kind: activitiesKind,
              sessions: {
                  index: activitySessionsIndex,
                  store: activitySessionsStore,
                  update: activitySessionsUpdate,
                  destroy: activitySessionsDestroy,
              },
          }
        : {
              index: facilitiesIndex,
              store: facilitiesStore,
              reorder: facilitiesReorder,
              show: facilitiesShow,
              update: facilitiesUpdate,
              kind: facilitiesKind,
              sessions: {
                  index: facilitySessionsIndex,
                  store: facilitySessionsStore,
                  update: facilitySessionsUpdate,
                  destroy: facilitySessionsDestroy,
              },
          };
}

type FacilityKindCopy = {
    title: string;
    description: string;
    icon: LucideIcon;
    addLabel: string;
    sheetDescription: string;
    namePlaceholder: string;
    discardTitle: string;
    emptyTitle: string;
    emptyDescription: string;
    summaryLabel: string;
    defaultBookedBy: App.Enums.FacilityBookedBy;
};

/** The words of each page. */
export const facilityKindCopy: Record<FacilityKind, FacilityKindCopy> = {
    activity: {
        title: 'Activities',
        description:
            'Tours and trips guests join, with their guides and boats.',
        icon: MapIcon,
        addLabel: 'Add activity',
        sheetDescription:
            'A tour or trip guests join. Add taxes and sessions on its page next.',
        namePlaceholder: 'e.g. River Safari',
        discardTitle: 'Discard this activity?',
        emptyTitle: 'No activities yet.',
        emptyDescription: 'Add the tours and trips guests can join.',
        summaryLabel: 'Activity summary',
        defaultBookedBy: 'person',
    },
    facility: {
        title: 'Facilities',
        description: 'Halls, rooms and equipment guests can book.',
        icon: Tent,
        addLabel: 'Add facility',
        sheetDescription:
            'A hall, room or piece of equipment staff can book. Add taxes and sessions on its page next.',
        namePlaceholder: 'e.g. Riverside Hall',
        discardTitle: 'Discard this facility?',
        emptyTitle: 'No facilities yet.',
        emptyDescription: 'Add the halls, rooms and equipment guests can book.',
        summaryLabel: 'Facility summary',
        defaultBookedBy: 'item',
    },
};
