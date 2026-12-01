import { Plus, TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';

export type FareOption = {
    value: string;
    label: string;
    amount: string | null;
};

/** The "+ New fare" choice, which opens the fare Sheet instead of being picked. */
const NEW_FARE = 'new';

/**
 * One price of a route: the fares that fit the field, "No charge" and "+ New fare". An item the route has that is not
 * a fare stays as the value, unlisted, with the server's warning under the field until staff pick a fare. Lives in
 * the route's Details form, so the value posts with the form.
 */
export function RoutePriceField({
    name,
    label,
    initialValue,
    fares,
    current,
    description,
    error,
    money,
    onNewFare,
}: {
    name: string;
    label: string;
    initialValue: string;
    fares: FareOption[];
    /** The route's own item, when it is not a fare: its name and the warning to show. */
    current: { value: string; label: string; warning: string } | null;
    description: string;
    error?: string;
    money: Intl.NumberFormat;
    /** Opens the fare Sheet. The callback picks the new fare in this field. */
    onNewFare: (pick: (fareId: number) => void) => void;
}) {
    const [value, setValue] = useState(initialValue);
    const wrapper = useRef<HTMLDivElement>(null);
    const options: EnumOption[] = [
        ...fares.map((fare) => ({
            value: fare.value,
            label: fare.label,
            description:
                fare.amount === null
                    ? undefined
                    : money.format(Number(fare.amount)),
        })),
        ...(current && !fares.some((fare) => fare.value === current.value)
            ? [{ value: current.value, label: current.label, hidden: true }]
            : []),
        {
            value: NEW_FARE,
            label: 'New fare',
            icon: <Plus className="size-4" />,
        },
    ];
    const warning = current && value === current.value ? current.warning : null;

    const pick = (fareId: number) => {
        setValue(String(fareId));
        // A value set from code sends no DOM event, so tell the form it changed (its Save stays off otherwise).
        const form = wrapper.current?.closest('form');
        requestAnimationFrame(() =>
            form?.dispatchEvent(new Event('change', { bubbles: true })),
        );
    };

    return (
        <Field data-invalid={!!error} ref={wrapper}>
            <FieldLabel htmlFor={name}>{label}</FieldLabel>
            <EnumSelect
                id={name}
                name={name}
                options={options}
                allLabel="No charge"
                value={value}
                onValueChange={(next) => {
                    if (next === NEW_FARE) {
                        onNewFare(pick);

                        return;
                    }

                    setValue(next);
                }}
                aria-invalid={!!error}
            />
            {warning ? (
                <p className="flex items-start gap-1.5 text-sm text-warning-text">
                    <TriangleAlert
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0"
                    />
                    {warning}
                </p>
            ) : (
                <FieldDescription>{description}</FieldDescription>
            )}
            <FieldError>{error}</FieldError>
        </Field>
    );
}
