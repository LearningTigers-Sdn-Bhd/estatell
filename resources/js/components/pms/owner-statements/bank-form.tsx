import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

/** The four bank fields. The owner portal and Settings › Unit owners both use it. */
export function BankForm({
    action,
    bank,
    onSaved,
}: {
    action: string;
    bank: App.Data.OwnerStatements.OwnerBankAccountData | null;
    onSaved?: () => void;
}) {
    const form = useForm({
        bank_name: bank?.bankName ?? '',
        account_name: bank?.accountName ?? '',
        account_number: bank?.accountNumber ?? '',
        swift_code: bank?.swiftCode ?? '',
    });
    const field = (
        name: keyof typeof form.data,
        label: string,
        hint?: string,
    ) => (
        <Field data-invalid={!!form.errors[name]}>
            <FieldLabel htmlFor={`bank-${name}`}>{label}</FieldLabel>
            <Input
                id={`bank-${name}`}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
                aria-invalid={!!form.errors[name]}
                autoComplete="off"
            />
            {hint && <FieldDescription>{hint}</FieldDescription>}
            <FieldError>{form.errors[name]}</FieldError>
        </Field>
    );

    return (
        <form
            className="flex flex-col gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(action, { preserveScroll: true, onSuccess: onSaved });
            }}
        >
            <FieldGroup>
                {field('bank_name', 'Bank name')}
                {field('account_name', 'Account holder name')}
                {field('account_number', 'Account number')}
                {field(
                    'swift_code',
                    'SWIFT code (optional)',
                    'Only needed for overseas transfers.',
                )}
            </FieldGroup>
            <Button
                type="submit"
                disabled={form.processing || !form.isDirty}
                className="self-start"
            >
                {form.processing && <Spinner data-icon="inline-start" />}
                Save bank details
            </Button>
        </form>
    );
}
