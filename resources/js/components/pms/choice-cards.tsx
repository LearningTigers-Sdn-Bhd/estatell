import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { cn } from '@/lib/utils';

export type Choice = {
    value: string;
    label: string;
    description: string;
    icon: LucideIcon;
    /** A field that belongs to this choice, shown under its description. */
    content?: ReactNode;
    /** Disables this choice only. */
    disabled?: boolean;
};

/**
 * A radio group shown as cards, each with an icon, a label and a description. Use it for a choice of two to four
 * options that needs explaining. With `name`, the chosen value is sent with a native form.
 */
export function ChoiceCards({
    id,
    name,
    legend,
    choices,
    value,
    onValueChange,
    disabled,
    error,
    className,
    radioPosition = 'left',
    columns = 2,
}: {
    id: string;
    name?: string;
    legend: string;
    choices: Choice[];
    value: string;
    onValueChange: (value: string) => void;
    disabled?: boolean;
    error?: string;
    className?: string;
    radioPosition?: 'left' | 'right';
    columns?: 1 | 2 | 3 | 4;
}) {
    return (
        <FieldSet className={className} data-invalid={!!error}>
            <FieldLegend variant="label">{legend}</FieldLegend>
            <RadioGroup
                name={name}
                value={value}
                onValueChange={(next) => onValueChange(String(next))}
                disabled={disabled}
                className={cn(
                    'grid gap-3',
                    columns === 4 && 'sm:grid-cols-2 lg:grid-cols-4',
                    columns === 3 && 'sm:grid-cols-3',
                    columns === 2 && 'sm:grid-cols-2',
                )}
            >
                {choices.map((choice) => (
                    <FieldLabel
                        key={choice.value}
                        htmlFor={`${id}-${choice.value}`}
                        // A disabled card is dimmed and shows it cannot be picked.
                        className={cn(
                            (disabled || choice.disabled) &&
                                'cursor-not-allowed *:cursor-not-allowed',
                        )}
                    >
                        <Field
                            orientation="horizontal"
                            className={cn(
                                'items-start',
                                (disabled || choice.disabled) && 'opacity-50',
                            )}
                            data-disabled={disabled || choice.disabled}
                        >
                            <RadioGroupItem
                                id={`${id}-${choice.value}`}
                                value={choice.value}
                                disabled={choice.disabled}
                                aria-invalid={!!error}
                                className={cn(
                                    'mt-0.5',
                                    radioPosition === 'right' && 'order-last',
                                )}
                            />
                            <FieldContent>
                                <span className="flex items-center gap-2 text-sm font-medium">
                                    <choice.icon className="size-4 text-muted-foreground" />
                                    {choice.label}
                                </span>
                                <FieldDescription>
                                    {choice.description}
                                </FieldDescription>
                                {choice.content}
                            </FieldContent>
                        </Field>
                    </FieldLabel>
                ))}
            </RadioGroup>
            <FieldError>{error}</FieldError>
        </FieldSet>
    );
}
