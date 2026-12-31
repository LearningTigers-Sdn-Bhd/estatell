import { DatePicker } from '@/components/pms/date-picker';
import { DateText } from '@/components/pms/date-text';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';

/** The day the money of a payment came in: the business date or an earlier day. It never moves the posting date. */
export function ReceivedOnField({
    id,
    value,
    onChange,
    businessDate,
    error,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    businessDate: string | null;
    error?: string;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>Received on</FieldLabel>
            <DatePicker
                id={id}
                variant="dropdown"
                value={value}
                onChange={onChange}
                max={businessDate ?? undefined}
                aria-invalid={!!error}
            />
            <FieldDescription>
                The day the money came in.
                {businessDate !== null &&
                    value !== '' &&
                    value < businessDate && (
                        <>
                            {' '}
                            Posts on <DateText date={businessDate} />.
                        </>
                    )}
            </FieldDescription>
            <FieldError>{error}</FieldError>
        </Field>
    );
}
