import { useForm } from '@inertiajs/react';
import { ChargeItemTaxesField } from '@/components/pms/charge-item-taxes-field';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/settings/extra-beds';

type ExtraBed = App.Data.ExtraBeds.ExtraBedData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The type to edit. Null adds one. */
    extraBed: ExtraBed | null;
    taxes: App.Data.Catalogues.ChargeItemTaxData[];
    currency: App.Data.Property.CurrencyData;
};

/** The fields a save sends, from a saved type. */
export function extraBedValues(extraBed: ExtraBed) {
    return {
        name: extraBed.name,
        quantity: String(extraBed.quantity),
        default_amount: extraBed.amount ?? '',
        tax_ids: extraBed.taxIds.map(String),
        active: extraBed.active,
    };
}

function ExtraBedForm({
    open,
    onOpenChange,
    extraBed,
    taxes,
    currency,
}: Props) {
    const form = useForm(
        extraBed
            ? extraBedValues(extraBed)
            : {
                  name: '',
                  quantity: '',
                  default_amount: '',
                  tax_ids: [] as string[],
                  active: true,
              },
    );
    const { data, errors } = form;
    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (extraBed) {
            form.put(update.url({ extraBed: extraBed.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={extraBed ? `Edit ${extraBed.name}` : 'Add type'}
            description="Something you put in a room for a guest, such as an extra bed or a mattress."
            errors={errors}
            onSubmit={submit}
            submitLabel={extraBed ? 'Save type' : 'Add type'}
            processing={form.processing}
        >
            <Field data-invalid={!!errors.name}>
                <FieldLabel htmlFor="extra-bed-name">Name</FieldLabel>
                <Input
                    id="extra-bed-name"
                    value={data.name}
                    maxLength={100}
                    placeholder="e.g. Extra mattress"
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!errors.name}
                />
                <FieldError>{errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!errors.quantity}>
                <FieldLabel htmlFor="extra-bed-quantity">
                    How many you own
                </FieldLabel>
                <Input
                    id="extra-bed-quantity"
                    type="number"
                    min={0}
                    max={9999}
                    placeholder="e.g. 3"
                    value={data.quantity}
                    onChange={(event) =>
                        form.setData('quantity', event.target.value)
                    }
                    aria-invalid={!!errors.quantity}
                />
                <FieldError>{errors.quantity}</FieldError>
            </Field>
            <Field data-invalid={!!errors.default_amount}>
                <FieldLabel htmlFor="extra-bed-default_amount">
                    Price per night
                </FieldLabel>
                <MoneyInput
                    id="extra-bed-default_amount"
                    value={data.default_amount}
                    onChange={(value) => form.setData('default_amount', value)}
                    currency={currency}
                    invalid={!!errors.default_amount}
                />
                <FieldDescription>
                    Leave empty when it is free. Staff can change the price for
                    each guest. A new price does not change beds already in
                    bookings.
                </FieldDescription>
                <FieldError>{errors.default_amount}</FieldError>
            </Field>
            <ChargeItemTaxesField
                taxes={taxes}
                currency={currency}
                value={data.tax_ids}
                onValueChange={(value) => form.setData('tax_ids', value)}
                error={errors.tax_ids}
            />
        </FormOverlay>
    );
}

/** Adds or edits a type of extra bed: its name, how many the property owns, its price per night and its taxes. */
export function ExtraBedDialog(props: Props) {
    return <ExtraBedForm key={useFreshOnOpen(props.open)} {...props} />;
}
