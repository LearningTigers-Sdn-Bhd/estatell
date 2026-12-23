import { Minus, Plus } from 'lucide-react';
import {
    MAX_PERCENT,
    MIN_PERCENT,
    stepPercent,
} from '@/components/pms/rate-calendar/dynamic-tiers';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupButton,
    InputGroupInput,
} from '@/components/ui/input-group';

/** A signed percent, with buttons that step it by 5. */
export function PercentInput({
    name,
    value,
    onChange,
    invalid,
}: {
    /** What the percent is of, for example "tier 2". */
    name: string;
    value: string;
    onChange: (percent: string) => void;
    invalid: boolean;
}) {
    return (
        <InputGroup className="w-36">
            <InputGroupAddon align="inline-start">
                <InputGroupButton
                    size="icon-xs"
                    aria-label={`Lower the rate, ${name}`}
                    onClick={() => onChange(stepPercent(value, -1))}
                >
                    <Minus />
                </InputGroupButton>
            </InputGroupAddon>
            <InputGroupInput
                aria-label={`Rate change in percent, ${name}. A minus lowers the rate.`}
                className="[appearance:textfield] px-0 text-center font-medium [&::-webkit-inner-spin-button]:appearance-none"
                type="number"
                min={MIN_PERCENT}
                max={MAX_PERCENT}
                step="0.01"
                placeholder="15"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={invalid}
            />
            <InputGroupAddon align="inline-end">
                %
                <InputGroupButton
                    size="icon-xs"
                    aria-label={`Raise the rate, ${name}`}
                    onClick={() => onChange(stepPercent(value, 1))}
                >
                    <Plus />
                </InputGroupButton>
            </InputGroupAddon>
        </InputGroup>
    );
}
