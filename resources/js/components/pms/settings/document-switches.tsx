import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import { index as bankAccountsIndex } from '@/routes/settings/bank-accounts';

/** One switch of a document settings page. */
export type DocumentSwitchOption<Key extends string> = {
    key: Key;
    label: string;
    description: string;
    /** Shows the switch off and disabled, with the reason as its description. */
    disabledReason?: string;
};

/**
 * A titled list of switches for what a document prints. Each switch saves by itself.
 */
export function DocumentSwitchList<Key extends string>({
    legend,
    options,
    value,
    onToggle,
}: {
    legend: string;
    options: DocumentSwitchOption<Key>[];
    value: Record<Key, boolean>;
    onToggle: (key: Key, checked: boolean) => void;
}) {
    return (
        <FieldSet>
            <FieldLegend variant="label">{legend}</FieldLegend>
            <div className="flex flex-col gap-4">
                {options.map((option) => {
                    const id = `switch-${option.key}`;

                    return (
                        <Field
                            key={option.key}
                            orientation="horizontal"
                            className="items-start"
                            data-disabled={option.disabledReason !== undefined}
                        >
                            <Switch
                                id={id}
                                checked={value[option.key]}
                                disabled={option.disabledReason !== undefined}
                                onCheckedChange={(checked) =>
                                    onToggle(option.key, checked)
                                }
                                className="mt-0.5"
                            />
                            <FieldContent>
                                <FieldLabel htmlFor={id}>
                                    {option.label}
                                </FieldLabel>
                                <FieldDescription>
                                    {option.disabledReason ??
                                        option.description}
                                </FieldDescription>
                            </FieldContent>
                        </Field>
                    );
                })}
            </div>
        </FieldSet>
    );
}

/**
 * The property's bank accounts, read only, as the documents print them, with a link to manage them.
 */
export function BankAccountsField({
    bankAccounts,
    description,
}: {
    bankAccounts: string[];
    description: string;
}) {
    return (
        <Field>
            <FieldLabel>Bank accounts</FieldLabel>
            {bankAccounts.length > 0 ? (
                <ul className="flex flex-col gap-1 text-sm">
                    {bankAccounts.map((line) => (
                        <li key={line}>{line}</li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">Not set</p>
            )}
            <FieldDescription>
                {description}{' '}
                <Link
                    href={bankAccountsIndex()}
                    className="inline-flex items-center gap-0.5 underline-offset-4 hover:underline"
                >
                    Manage bank accounts
                    <ArrowUpRight className="size-3.5" />
                </Link>
            </FieldDescription>
        </Field>
    );
}
