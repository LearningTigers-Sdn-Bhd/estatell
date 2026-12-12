import { useForm } from '@inertiajs/react';
import { formatDate, DateText } from '@/components/pms/date-text';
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
import {
    Combobox,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
} from '@/components/ui/combobox';
import { Textarea } from '@/components/ui/textarea';
import { swap, swapPreview } from '@/routes/reservations/units';

type Preview = App.Data.Reservations.UnitSwapPreviewData;
type Option = App.Data.Reservations.UnitSwapOptionData;

/**
 * A searchable list of the guests whose stays overlap: type a name or a room. A guest who cannot swap is greyed out
 * with the reason, and cannot be picked.
 */
function SwapGuestPicker({
    options,
    value,
    onValueChange,
    invalid,
}: {
    options: Option[];
    value: string;
    onValueChange: (value: string) => void;
    invalid: boolean;
}) {
    const selected =
        options.find((option) => String(option.id) === value) ?? null;
    const available = options.filter((option) => option.reason === null);

    return (
        <Combobox
            items={options}
            value={selected}
            onValueChange={(next) =>
                onValueChange(next ? String((next as Option).id) : '')
            }
            itemToStringLabel={(item: Option) => `${item.room} · ${item.guest}`}
            itemToStringValue={(item: Option) => String(item.id)}
            isItemEqualToValue={(item: Option, other: Option) =>
                item.id === other.id
            }
            autoHighlight
        >
            <ComboboxInput
                id="swap-other_unit_id"
                placeholder={
                    available.length === 0
                        ? 'No guest can swap. Search to see why.'
                        : 'Search by guest or room'
                }
                showClear
                aria-invalid={invalid}
                className="w-full"
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                }}
            />
            <ComboboxContent>
                <ComboboxEmpty>No guest or room matches.</ComboboxEmpty>
                <ComboboxList>
                    {(item: Option) => (
                        <ComboboxItem
                            key={item.id}
                            value={item}
                            disabled={item.reason !== null}
                        >
                            <span className="flex min-w-0 flex-col">
                                <span className="truncate">
                                    {item.room} · {item.guest}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {item.roomType} · {formatDate(item.arrival)}{' '}
                                    → {formatDate(item.departure)} ·{' '}
                                    {item.status}
                                    {item.reason === null && item.sameDates
                                        ? ' · Same dates'
                                        : ''}
                                </span>
                                {item.reason !== null && (
                                    <span className="text-xs">
                                        {item.reason}
                                    </span>
                                )}
                            </span>
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}

/** What the dialog reads of the unit: the reservation page passes its unit, the Timeline builds it from the stay. */
export type SwapUnit = Pick<
    App.Data.Reservations.ReservationUnitData,
    'id' | 'roomType' | 'primaryGuest' | 'arrival' | 'departure'
>;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    unit: SwapUnit;
    /** The guest picked when the Dialog opens, for a bar dropped on another guest's bar on the Timeline. */
    initialOtherUnitId?: number | null;
};

function SwapRoomForm({
    open,
    onOpenChange,
    reservationId,
    unit,
    initialOtherUnitId = null,
}: Props) {
    const key = { reservation: reservationId, unit: unit.id };
    const form = useForm({
        other_unit_id:
            initialOtherUnitId === null ? '' : String(initialOtherUnitId),
        reason: '',
    });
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
    const pickedRefused = picked !== undefined && picked.reason !== null;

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
                pickedRefused ||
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
                    <SwapGuestPicker
                        options={preview.options}
                        value={data.other_unit_id}
                        onValueChange={(value) =>
                            form.setData('other_unit_id', value)
                        }
                        invalid={!!pickError}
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
                            Guests who stay on the same nights. A guest greyed
                            out cannot swap; the reason is below the name.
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
