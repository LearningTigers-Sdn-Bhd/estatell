import { Plus, Trash2 } from 'lucide-react';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

export type PricePart = {
    /** Names the part on the page: a new one has no id yet. */
    key: string;
    id: number | null;
    name: string;
    charge_item_id: string;
    /** What it takes of the flat single supplement. */
    single_supplement_amount: string;
};

/**
 * The parts of a package's price that are charged on their own item, such as a tour run by another company. Each follows
 * the taxes of its charge item; the amounts are typed under each price.
 */
export function PricePartsFields({
    parts,
    chargeItems,
    showSupplement,
    splitPolicyFees,
    currency,
    errors,
    onChange,
    onSplitPolicyFees,
}: {
    parts: PricePart[];
    chargeItems: App.Data.Rates.PricePartChargeItemData[];
    /** The plan has a flat single supplement, so a part can take some of it. */
    showSupplement: boolean;
    splitPolicyFees: boolean;
    currency: App.Data.Property.CurrencyData;
    errors: Record<string, string | undefined>;
    onChange: (parts: PricePart[]) => void;
    onSplitPolicyFees: (split: boolean) => void;
}) {
    const options = chargeItems.map((item) => ({
        value: String(item.id),
        label: item.active ? item.name : `${item.name} (off)`,
        description: item.taxes,
    }));
    const set = (index: number, values: Partial<PricePart>) =>
        onChange(
            parts.map((part, position) =>
                position === index ? { ...part, ...values } : part,
            ),
        );

    return (
        <FieldSet>
            <FieldLegend variant="label">Price parts</FieldLegend>
            <FieldDescription>
                Split the price when part of it is taxed differently, such as a
                tour run by another company or a park fee. Each part prints on
                its own line and follows the taxes of its charge item. What is
                left is your own part. With no parts, the whole price is taxed
                as a room.
            </FieldDescription>
            {parts.length > 0 && (
                <div className="overflow-auto rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name on the invoice</TableHead>
                                <TableHead>Charge item</TableHead>
                                {showSupplement && (
                                    <TableHead>
                                        Part of single supplement
                                    </TableHead>
                                )}
                                <TableHead className="w-12">
                                    <span className="sr-only">Remove</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {parts.map((part, index) => (
                                <TableRow key={part.key}>
                                    <TableCell className="align-top">
                                        <Input
                                            aria-label="Part name"
                                            className="w-64"
                                            maxLength={100}
                                            placeholder="Other tours"
                                            value={part.name}
                                            aria-invalid={
                                                !!errors[`parts.${index}.name`]
                                            }
                                            onChange={(event) =>
                                                set(index, {
                                                    name: event.target.value,
                                                })
                                            }
                                        />
                                        <FieldError>
                                            {errors[`parts.${index}.name`]}
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <SearchableSelect
                                            aria-label="Charge item"
                                            className="w-56"
                                            options={options}
                                            value={part.charge_item_id}
                                            onValueChange={(value) =>
                                                set(index, {
                                                    charge_item_id: value,
                                                })
                                            }
                                            invalid={
                                                !!errors[
                                                    `parts.${index}.charge_item_id`
                                                ]
                                            }
                                            clearable={false}
                                            placeholder="Pick a charge item"
                                        />
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {
                                                options.find(
                                                    (option) =>
                                                        option.value ===
                                                        part.charge_item_id,
                                                )?.description
                                            }
                                        </p>
                                        <FieldError>
                                            {
                                                errors[
                                                    `parts.${index}.charge_item_id`
                                                ]
                                            }
                                        </FieldError>
                                    </TableCell>
                                    {showSupplement && (
                                        <TableCell className="align-top">
                                            <InputGroup className="w-44">
                                                <InputGroupAddon>
                                                    {currency.code}
                                                </InputGroupAddon>
                                                <InputGroupInput
                                                    aria-label="Part of single supplement"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    inputMode="decimal"
                                                    placeholder="0.00"
                                                    value={
                                                        part.single_supplement_amount
                                                    }
                                                    onChange={(event) =>
                                                        set(index, {
                                                            single_supplement_amount:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                            </InputGroup>
                                            <FieldError>
                                                {
                                                    errors[
                                                        `parts.${index}.single_supplement_amount`
                                                    ]
                                                }
                                            </FieldError>
                                        </TableCell>
                                    )}
                                    <TableCell className="align-top">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Remove ${part.name || 'part'}`}
                                            onClick={() =>
                                                onChange(
                                                    parts.filter(
                                                        (other) =>
                                                            other.key !==
                                                            part.key,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
            <div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={parts.length >= 10}
                    onClick={() =>
                        onChange([
                            ...parts,
                            {
                                key: crypto.randomUUID(),
                                id: null,
                                name: '',
                                charge_item_id: '',
                                single_supplement_amount: '',
                            },
                        ])
                    }
                >
                    <Plus data-icon="inline-start" />
                    Add part
                </Button>
            </div>
            {parts.length > 0 && (
                <Field orientation="horizontal">
                    <Checkbox
                        id="split-policy-fees"
                        checked={splitPolicyFees}
                        onCheckedChange={(checked) =>
                            onSplitPolicyFees(checked === true)
                        }
                    />
                    <FieldContent>
                        <FieldLabel htmlFor="split-policy-fees">
                            Split fees the same way
                        </FieldLabel>
                        <FieldDescription>
                            Cancellation, no-show and early departure fees of
                            this package split like its price. Off taxes the
                            whole fee.
                        </FieldDescription>
                    </FieldContent>
                </Field>
            )}
        </FieldSet>
    );
}
