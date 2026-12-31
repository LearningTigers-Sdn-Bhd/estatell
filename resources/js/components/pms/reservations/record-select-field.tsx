import { SearchableSelect } from '@/components/pms/searchable-select';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';

type NamedRecord = { id: number; name: string };

/**
 * An optional, searchable pick of one named record of the booking, None while empty: the Sales person and Market segment
 * fields of the booking form and the Edit booking details Sheet. The list holds the records that can be picked now; the one
 * the booking has (`current`) is kept in it when it can no longer be picked, so the pick still shows.
 */
export function RecordSelectField({
    id,
    label,
    value,
    onValueChange,
    records,
    current = null,
    error,
}: {
    id: string;
    label: string;
    /** The record id as text, or an empty string for none. */
    value: string;
    onValueChange: (value: string) => void;
    records: NamedRecord[];
    current?: NamedRecord | null;
    error?: string;
}) {
    const options =
        current !== null && !records.some((record) => record.id === current.id)
            ? [current, ...records]
            : records;

    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <SearchableSelect
                id={id}
                options={options.map((record) => ({
                    value: String(record.id),
                    label: record.name,
                }))}
                placeholder="None"
                value={value}
                onValueChange={onValueChange}
                invalid={!!error}
            />
            <FieldError>{error}</FieldError>
        </Field>
    );
}
