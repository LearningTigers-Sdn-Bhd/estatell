import type { EnumOption } from '@/components/pms/enum-select';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldLabel,
    FieldTitle,
} from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';

/** An enum option with a description, from an enum's `options()`. */
export type ChoiceOption = EnumOption & { description: string };

/** Radio cards in a row: a label and a description each. */
export function ChoiceCards({
    name,
    options,
    value,
    onChange,
}: {
    name: string;
    options: ChoiceOption[];
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <RadioGroup
            value={value}
            onValueChange={(next) => onChange(next as string)}
            className="grid gap-3 sm:grid-cols-3"
        >
            {options.map((option) => (
                <FieldLabel
                    key={option.value}
                    htmlFor={`${name}-${option.value}`}
                >
                    <Field orientation="horizontal">
                        <RadioGroupItem
                            id={`${name}-${option.value}`}
                            value={option.value}
                        />
                        <FieldContent>
                            <FieldTitle>{option.label}</FieldTitle>
                            <FieldDescription>
                                {option.description}
                            </FieldDescription>
                        </FieldContent>
                    </Field>
                </FieldLabel>
            ))}
        </RadioGroup>
    );
}
