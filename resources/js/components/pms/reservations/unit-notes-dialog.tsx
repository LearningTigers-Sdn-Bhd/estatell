import { useForm } from '@inertiajs/react';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { RemarksFields } from '@/components/pms/reservations/remarks-fields';
import type { RemarksValue } from '@/components/pms/reservations/remarks-fields';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/reservations/units/remarks';

/** What the Dialog reads: the unit page passes its unit, the All view builds it from the row. `place` is the room or the room type. */
export type NotesUnit = {
    id: number;
    place: string;
    primaryGuest: string | null;
    notes: string | null;
    remarks: App.Data.Reservations.ReservationRemarkData[];
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    unit: NotesUnit;
    remarkKinds: EnumOption[];
};

function UnitNotesForm({
    open,
    onOpenChange,
    reservationId,
    unit,
    remarkKinds,
}: Props) {
    const form = useForm<{ notes: string; remarks: RemarksValue }>({
        notes: unit.notes ?? '',
        remarks: Object.fromEntries(
            unit.remarks.map((remark) => [remark.kind, remark.body]),
        ),
    });

    const submit = () => {
        form.put(update.url({ reservation: reservationId, unit: unit.id }), {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title="Room notes"
            description={`${unit.place} · ${unit.primaryGuest ?? 'No primary guest'}. For this room only.`}
            errors={form.errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel="Save notes"
            processing={form.processing}
        >
            <Field data-invalid={!!form.errors.notes}>
                <FieldLabel htmlFor="unit-notes">Notes</FieldLabel>
                <Textarea
                    id="unit-notes"
                    rows={2}
                    maxLength={2000}
                    value={form.data.notes}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                    aria-invalid={!!form.errors.notes}
                />
                <FieldError>{form.errors.notes}</FieldError>
            </Field>
            <RemarksFields
                idPrefix="unit-remarks"
                kinds={remarkKinds}
                value={form.data.remarks}
                onChange={(remarks) => form.setData('remarks', remarks)}
                errors={form.errors}
            />
        </FormOverlay>
    );
}

/**
 * Edits the notes and the remarks of one unit of a booking. The whole booking's are edited from More → Edit remarks.
 */
export function UnitNotesDialog(props: Props) {
    return <UnitNotesForm key={useFreshOnOpen(props.open)} {...props} />;
}
