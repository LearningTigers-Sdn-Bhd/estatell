import { useForm } from '@inertiajs/react';
import { formatDate, DateText } from '@/components/pms/date-text';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useUnitPreview } from '@/components/pms/reservations/use-unit-preview';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { swap, swapPreview } from '@/routes/reservations/units';

type Preview = App.Data.Reservations.UnitSwapPreviewData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    unit: App.Data.Reservations.ReservationUnitData;
};

function SwapRoomForm({ open, onOpenChange, reservationId, unit }: Props) {
    const key = { reservation: reservationId, unit: unit.id };
    const form = useForm({ other_unit_id: '', reason: '' });
    const { data, errors } = form;
    const { preview, isCurrent } = useUnitPreview<Preview>(
        swapPreview.url(key),
        open,
        { other_unit_id: data.other_unit_id },
    );
    const noun = preview?.sellsBeds ? 'bed' : 'room';
    const picked = preview?.options.find(
        (option) => String(option.id) === data.other_unit_id,
    );
    const pickError =
        (isCurrent ? preview?.pickError : null) ?? errors.other_unit_id;

    const submit = () => {
        form.post(swap.url(key), {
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
            title={`Swap ${noun} · ${unit.roomType}`}
            description={
                <>
                    {unit.primaryGuest ?? 'No primary guest'} ·{' '}
                    <DateText date={unit.arrival} /> →{' '}
                    <DateText date={unit.departure} />
                    {preview?.current && ` · Now in ${preview.current}`}
                </>
            }
            errors={errors}
            onSubmit={submit}
            submitLabel={`Swap ${noun}s`}
            processing={form.processing}
            submitDisabled={
                !isCurrent ||
                preview === null ||
                preview.error !== null ||
                preview.pickError !== null ||
                data.other_unit_id === '' ||
                data.reason.trim() === ''
            }
        >
            {preview?.error != null && (
                <p className="text-sm text-destructive">{preview.error}</p>
            )}
            {preview !== null && preview.error === null && (
                <Field data-invalid={!!pickError}>
                    <FieldLabel htmlFor="swap-other_unit_id">
                        Swap with
                    </FieldLabel>
                    <EnumSelect
                        id="swap-other_unit_id"
                        options={preview.options.map((option) => ({
                            value: String(option.id),
                            label: `${option.room} · ${option.guest}`,
                            description: `${option.roomType} · ${formatDate(option.arrival)} → ${formatDate(option.departure)} · ${option.status}`,
                            group: option.sameDates
                                ? 'Same dates'
                                : 'Other dates that fit',
                        }))}
                        value={data.other_unit_id}
                        onValueChange={(value) =>
                            form.setData('other_unit_id', value)
                        }
                        placeholder={
                            preview.options.length === 0
                                ? 'No guest to swap with'
                                : 'Choose a guest'
                        }
                        disabled={preview.options.length === 0}
                        aria-invalid={!!pickError}
                    />
                    {picked !== undefined && !pickError ? (
                        <FieldDescription>
                            {unit.primaryGuest ?? 'This guest'}:{' '}
                            {preview.current} → {picked.room}. {picked.guest}:{' '}
                            {picked.room} → {preview.current}. Dates and prices
                            stay.
                        </FieldDescription>
                    ) : (
                        <FieldDescription>
                            Only guests whose dates do not clash with another
                            booking are listed.
                        </FieldDescription>
                    )}
                    <FieldError>{pickError}</FieldError>
                </Field>
            )}
            <Field data-invalid={!!errors.reason}>
                <FieldLabel htmlFor="swap-reason">Reason</FieldLabel>
                <Textarea
                    id="swap-reason"
                    value={data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    maxLength={500}
                    rows={2}
                    aria-invalid={!!errors.reason}
                />
                <FieldError>{errors.reason}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/**
 * Swap the room or bed of two guests in one step, also when no room is free in between. The preview lists the guests
 * whose stays fit, and checks the one picked again.
 */
export function SwapRoomDialog(props: Props) {
    return <SwapRoomForm key={useFreshOnOpen(props.open)} {...props} />;
}
