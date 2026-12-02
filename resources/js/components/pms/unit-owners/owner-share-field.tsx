import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

export function OwnerShareField({
    value,
    error,
    onChange,
}: {
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor="ownership-share">Owner share (%)</FieldLabel>
            <Input
                id="ownership-share"
                type="number"
                inputMode="decimal"
                min="0"
                max="100"
                step="0.01"
                required
                value={value}
                aria-invalid={!!error}
                aria-describedby={error ? 'ownership-share-error' : undefined}
                onChange={(event) => onChange(event.target.value)}
            />
            <FieldError id="ownership-share-error">{error}</FieldError>
        </Field>
    );
}
