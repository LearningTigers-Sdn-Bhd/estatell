import { PhoneInput } from '@/components/pms/phone-input';
import {
    MultiTransportPicker,
    NewVehicleFields,
    PickRow,
    TransportPicker,
} from '@/components/pms/transport-picker';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import {
    nameKey,
    pickFields,
    pickOf,
    pickStatus,
    picksFields,
} from '@/lib/transport-picks';
import type { TransportPick, TransportPickOption } from '@/lib/transport-picks';

/** The boat, the person in charge and the assistants of a sailing or job, as picks, and the phone of a new person in charge. */
export type BoatCrewPicks = {
    boat: TransportPick | null;
    in_charge: TransportPick | null;
    in_charge_phone: string;
    assistants: TransportPick[];
    /** Reg. no. and seats of a new boat, as typed. */
    boat_registration: string;
    boat_seats: string;
};

export function boatPickOptions(
    boats: App.Data.Boats.BoatData[],
): TransportPickOption[] {
    return boats.map((boat) => ({
        id: boat.id,
        name: boat.name,
        description: boat.seats === null ? undefined : `${boat.seats} seats`,
        active: boat.active,
    }));
}

export function crewPickOptions(
    crew: App.Data.Boats.BoatCrewMemberData[],
): TransportPickOption[] {
    return crew.map((member) => ({
        id: member.id,
        name: member.name,
        description: member.phone ?? undefined,
        active: member.active,
    }));
}

const isNew = (pick: TransportPick | null, options: TransportPickOption[]) =>
    pick !== null && pickStatus(pick, options) === 'new';

/** The picks of a stored boat and crew, for a form's first values. */
export function boatCrewPicks(
    boatId: number | null,
    inChargeId: number | null,
    assistantIds: number[],
    boats: TransportPickOption[],
    crew: TransportPickOption[],
): BoatCrewPicks {
    return {
        boat: pickOf(boatId, boats),
        in_charge: pickOf(inChargeId, crew),
        in_charge_phone: '',
        boat_registration: '',
        boat_seats: '',
        assistants: assistantIds.flatMap((id) => {
            const pick = pickOf(id, crew);

            return pick === null ? [] : [pick];
        }),
    };
}

/**
 * What the picks send: ids for listed rows, names for typed ones (`boat_name`, `in_charge_name`, `assistant_names`),
 * and the details only for a new boat or person in charge.
 */
export function boatCrewRequest(
    picks: BoatCrewPicks,
    boats: TransportPickOption[],
    crew: TransportPickOption[],
) {
    const boat = pickFields(picks.boat);
    const person = pickFields(picks.in_charge);
    const assistants = picksFields(picks.assistants);

    return {
        boat_id: boat.id,
        boat_name: boat.name,
        boat_registration: isNew(picks.boat, boats)
            ? picks.boat_registration
            : null,
        boat_seats:
            isNew(picks.boat, boats) && picks.boat_seats !== ''
                ? picks.boat_seats
                : null,
        in_charge_id: person.id,
        in_charge_name: person.name,
        in_charge_phone: isNew(picks.in_charge, crew)
            ? picks.in_charge_phone
            : null,
        assistant_ids: assistants.ids,
        assistant_names: assistants.names,
    };
}

/**
 * Boat, In charge and Assistants as type-or-create pickers, shared by Change boat and crew and Trip or job. Picking
 * someone in charge takes them off the assistants. See docs/24-transportation/05-vehicles-crew.md#add-by-name.
 */
export function BoatCrewFields({
    idPrefix,
    boats,
    crew,
    value,
    onChange,
    errors,
    boatPlaceholder = 'No boat. Type to add one.',
    hiddenBoat,
    hiddenCrew,
}: {
    idPrefix: string;
    boats: TransportPickOption[];
    crew: TransportPickOption[];
    value: BoatCrewPicks;
    onChange: (value: BoatCrewPicks) => void;
    /** The form's errors, keyed by the fields the server checks (`boat_id`, `boat_name`, …). */
    errors: Partial<Record<string, string>>;
    boatPlaceholder?: string;
    hiddenBoat?: (id: number) => boolean;
    hiddenCrew?: (id: number) => boolean;
}) {
    const boatError = errors.boat_id ?? errors.boat_name;
    const inChargeError = errors.in_charge_id ?? errors.in_charge_name;
    const assistantsError = errors.assistant_ids ?? errors.assistant_names;
    const isNewBoat =
        value.boat !== null && pickStatus(value.boat, boats) === 'new';
    const isNewInCharge =
        value.in_charge !== null && pickStatus(value.in_charge, crew) === 'new';

    return (
        <>
            <PickRow
                columns={2}
                detail={
                    isNewBoat && (
                        <NewVehicleFields
                            idPrefix={`${idPrefix}-boat`}
                            boat
                            registration={value.boat_registration}
                            seats={value.boat_seats}
                            onRegistrationChange={(registration) =>
                                onChange({
                                    ...value,
                                    boat_registration: registration,
                                })
                            }
                            onSeatsChange={(seats) =>
                                onChange({ ...value, boat_seats: seats })
                            }
                            registrationError={errors.boat_registration}
                            seatsError={errors.boat_seats}
                        />
                    )
                }
            >
                <Field data-invalid={!!boatError}>
                    <FieldLabel htmlFor={`${idPrefix}-boat`}>Boat</FieldLabel>
                    <TransportPicker
                        id={`${idPrefix}-boat`}
                        name="boat"
                        options={boats}
                        hidden={hiddenBoat}
                        placeholder={boatPlaceholder}
                        value={value.boat}
                        onValueChange={(boat) => onChange({ ...value, boat })}
                        invalid={!!boatError}
                    />
                    <FieldError>{boatError}</FieldError>
                </Field>
            </PickRow>
            <PickRow
                detail={
                    isNewInCharge && (
                        <Field data-invalid={!!errors.in_charge_phone}>
                            <FieldLabel htmlFor={`${idPrefix}-in-charge-phone`}>
                                Phone (optional)
                            </FieldLabel>
                            <PhoneInput
                                id={`${idPrefix}-in-charge-phone`}
                                value={value.in_charge_phone}
                                onChange={(phone) =>
                                    onChange({
                                        ...value,
                                        in_charge_phone: phone,
                                    })
                                }
                                invalid={!!errors.in_charge_phone}
                            />
                            <FieldError>{errors.in_charge_phone}</FieldError>
                        </Field>
                    )
                }
            >
                <Field data-invalid={!!inChargeError}>
                    <FieldLabel htmlFor={`${idPrefix}-in-charge`}>
                        In charge
                    </FieldLabel>
                    <TransportPicker
                        id={`${idPrefix}-in-charge`}
                        name="in_charge"
                        options={crew}
                        hidden={hiddenCrew}
                        placeholder="Nobody. Type to add someone."
                        value={value.in_charge}
                        onValueChange={(person) =>
                            onChange({
                                ...value,
                                in_charge: person,
                                assistants: value.assistants.filter(
                                    (pick) =>
                                        person === null ||
                                        nameKey(pick.name) !==
                                            nameKey(person.name),
                                ),
                            })
                        }
                        invalid={!!inChargeError}
                    />
                    <FieldError>{inChargeError}</FieldError>
                </Field>
            </PickRow>
            <Field data-invalid={!!assistantsError}>
                <FieldLabel htmlFor={`${idPrefix}-assistants`}>
                    Assistants
                </FieldLabel>
                <MultiTransportPicker
                    id={`${idPrefix}-assistants`}
                    name="assistants"
                    options={crew}
                    hidden={(id) =>
                        (hiddenCrew?.(id) ?? false) ||
                        id === value.in_charge?.id
                    }
                    placeholder="Choose or type assistants, e.g. Razak"
                    value={value.assistants}
                    onValueChange={(assistants) =>
                        onChange({ ...value, assistants })
                    }
                    invalid={!!assistantsError}
                />
                <FieldError>{assistantsError}</FieldError>
            </Field>
        </>
    );
}
