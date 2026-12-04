import { useForm } from '@inertiajs/react';
import {
    BoatCrewFields,
    boatCrewPicks,
    boatCrewRequest,
    boatPickOptions,
    crewPickOptions,
} from '@/components/pms/boats/boat-crew-fields';
import type { BoatCrewPicks } from '@/components/pms/boats/boat-crew-fields';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { save, store } from '@/routes/boats/sailings';

type Group = App.Data.Boats.BoatBoardGroupData;
type Boat = App.Data.Boats.BoatData;
type CrewMember = App.Data.Boats.BoatCrewMemberData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** `change` saves the boat and crew of the group's sailing. `add` adds another boat to the group's departure. */
    mode: 'change' | 'add';
    group: Group;
    date: string;
    /** The date in words for the title, for example "11 Nov". */
    dateLabel: string;
    boats: Boat[];
    crew: CrewMember[];
    /** The boat and crew of every running sailing of the date: those of the other sailings at the same time are hidden. */
    sailingCrews: App.Data.Boats.BoatSailingCrewData[];
};

/**
 * Change boat and crew: the Boat, the person In charge and the Assistants of one sailing, saved through `SaveSailing`.
 * The same Dialog adds a boat to a departure (`AddSailingBoat`), which needs a boat. The server refuses a boat or crew
 * member that is unavailable, and that shows as a toast. A boat or crew member already on another sailing that leaves
 * at the same time, Boat in or Boat out, is not listed. A boat or person can be typed by name: the server adds them
 * when the sailing saves (docs/24-transportation/05-vehicles-crew.md#add-by-name).
 */
export function BoatSailingDialog(props: Props) {
    return <BoatSailingForm key={useFreshOnOpen(props.open)} {...props} />;
}

function BoatSailingForm({
    open,
    onOpenChange,
    mode,
    group,
    date,
    dateLabel,
    boats,
    crew,
    sailingCrews,
}: Props) {
    const isAdd = mode === 'add';
    const boatOptions = boatPickOptions(boats);
    const crewOptions = crewPickOptions(crew);
    const form = useForm<
        {
            boat_departure_id: number | null;
            boat_sailing_id: number | null;
            date: string;
        } & BoatCrewPicks
    >({
        boat_departure_id: group.departureId,
        boat_sailing_id: isAdd ? null : group.sailingId,
        date,
        ...(isAdd
            ? boatCrewPicks(null, null, [], boatOptions, crewOptions)
            : boatCrewPicks(
                  group.boatId,
                  group.inChargeId,
                  group.assistantIds,
                  boatOptions,
                  crewOptions,
              )),
    });

    const sameTime = sailingCrews.filter(
        (sailing) =>
            sailing.time === group.time && (isAdd || sailing.key !== group.key),
    );
    const takenBoats = new Set(sameTime.map((sailing) => sailing.boatId));
    const takenCrew = new Set(sameTime.flatMap((sailing) => sailing.crewIds));

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        form.transform((data) => ({
            boat_departure_id: data.boat_departure_id,
            boat_sailing_id: data.boat_sailing_id,
            date: data.date,
            ...boatCrewRequest(data, boatOptions, crewOptions),
        }));

        if (isAdd) {
            form.post(store.url(), options);
        } else {
            form.put(save.url(), options);
        }
    };

    return (
        <FormOverlay
            variant="dialog"
            size="md"
            open={open}
            onOpenChange={onOpenChange}
            title={`${isAdd ? 'Add boat' : 'Change boat and crew'} · ${group.title} · ${dateLabel}`}
            errors={form.errors}
            onSubmit={submit}
            submitLabel={isAdd ? 'Add boat' : 'Save'}
            processing={form.processing}
            submitDisabled={isAdd && form.data.boat === null}
        >
            <BoatCrewFields
                idPrefix="sailing"
                boats={boatOptions}
                crew={crewOptions}
                value={form.data}
                onChange={(picks) =>
                    form.setData((data) => ({ ...data, ...picks }))
                }
                errors={form.errors}
                boatPlaceholder={
                    isAdd
                        ? 'Choose or type a boat'
                        : 'No boat. Type to add one.'
                }
                hiddenBoat={(id) => takenBoats.has(id)}
                hiddenCrew={(id) => takenCrew.has(id)}
            />
        </FormOverlay>
    );
}
