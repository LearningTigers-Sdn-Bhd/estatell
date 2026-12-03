import { Form } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import PasswordInput from '@/components/password-input';
import { CountrySelect } from '@/components/pms/country-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';

export type SetupMethod = EnumOption & { description: string };

const ownershipOptions: EnumOption[] = [
    { value: '0', label: 'One owner' },
    { value: '1', label: 'Several owners' },
];

/**
 * The Create property Sheet shared by the admin and partner Properties pages. `form` is the `store.form()` of the
 * page's own route.
 */
export function CreatePropertySheet({
    form,
    label = 'Create property',
    types,
    countries,
    setupMethods,
    passwordRules,
    showOwnership = false,
}: {
    form: { action: string; method: 'post' };
    /** The trigger button text. */
    label?: string;
    types: EnumOption[];
    /** Country options with Malaysia first. Malaysia is preselected. */
    countries: EnumOption[];
    setupMethods: SetupMethod[];
    passwordRules: string;
    /** Ask who owns the units. Only the admin page does: it turns the Unit owners feature on. */
    showOwnership?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [country, setCountry] = useState('MY');
    const [setupMethod, setSetupMethod] = useState(
        setupMethods[0]?.value ?? 'email_link',
    );

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger render={<Button />}>
                <Plus data-icon="inline-start" />
                {label}
            </SheetTrigger>
            <SheetContent className="sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>Create property</SheetTitle>
                    <SheetDescription>
                        Create the property and its owner account together.
                    </SheetDescription>
                </SheetHeader>

                <Form
                    {...form}
                    className="flex min-h-0 flex-1 flex-col"
                    resetOnSuccess
                    onSuccess={() => {
                        setOpen(false);
                        setCountry('MY');
                    }}
                >
                    {({ processing, errors }) => (
                        <>
                            <FieldGroup className="overflow-y-auto px-4 pb-4">
                                <Field data-invalid={!!errors.property_name}>
                                    <FieldLabel htmlFor="property_name">
                                        Property name
                                    </FieldLabel>
                                    <Input
                                        id="property_name"
                                        name="property_name"
                                        autoComplete="organization"
                                        autoFocus
                                        aria-invalid={!!errors.property_name}
                                    />
                                    <FieldError>
                                        {errors.property_name}
                                    </FieldError>
                                </Field>

                                <Field data-invalid={!!errors.type}>
                                    <FieldLabel htmlFor="type">
                                        Property type
                                    </FieldLabel>
                                    <Select name="type" items={types}>
                                        <SelectTrigger
                                            id="type"
                                            className="w-full"
                                            aria-invalid={!!errors.type}
                                        >
                                            <SelectValue placeholder="Select a type" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectGroup>
                                                {types.map((option) => (
                                                    <SelectItem
                                                        key={option.value}
                                                        value={option.value}
                                                    >
                                                        {option.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectGroup>
                                        </SelectContent>
                                    </Select>
                                    <FieldError>{errors.type}</FieldError>
                                </Field>

                                {showOwnership && (
                                    <Field data-invalid={!!errors.unit_owners}>
                                        <FieldLabel htmlFor="unit_owners">
                                            Who owns the units?
                                        </FieldLabel>
                                        <Select
                                            name="unit_owners"
                                            items={ownershipOptions}
                                            defaultValue="0"
                                        >
                                            <SelectTrigger
                                                id="unit_owners"
                                                className="w-full"
                                                aria-invalid={
                                                    !!errors.unit_owners
                                                }
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectGroup>
                                                    {ownershipOptions.map(
                                                        (option) => (
                                                            <SelectItem
                                                                key={
                                                                    option.value
                                                                }
                                                                value={
                                                                    option.value
                                                                }
                                                            >
                                                                {option.label}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectGroup>
                                            </SelectContent>
                                        </Select>
                                        <FieldDescription>
                                            Several owners turns on Unit owners:
                                            each owner gets a read-only login
                                            and monthly statements.
                                        </FieldDescription>
                                        <FieldError>
                                            {errors.unit_owners}
                                        </FieldError>
                                    </Field>
                                )}

                                <Field data-invalid={!!errors.country_code}>
                                    <FieldLabel htmlFor="country_code">
                                        Country
                                    </FieldLabel>
                                    <CountrySelect
                                        id="country_code"
                                        value={country}
                                        onValueChange={setCountry}
                                        options={countries}
                                        invalid={!!errors.country_code}
                                    />
                                    <input
                                        type="hidden"
                                        name="country_code"
                                        value={country}
                                    />
                                    <FieldDescription>
                                        The owner confirms currency and time
                                        zone for countries other than Malaysia
                                        in the setup wizard.
                                    </FieldDescription>
                                    <FieldError>
                                        {errors.country_code}
                                    </FieldError>
                                </Field>

                                <Field data-invalid={!!errors.owner_name}>
                                    <FieldLabel htmlFor="owner_name">
                                        Owner name
                                    </FieldLabel>
                                    <Input
                                        id="owner_name"
                                        name="owner_name"
                                        autoComplete="name"
                                        aria-invalid={!!errors.owner_name}
                                    />
                                    <FieldError>{errors.owner_name}</FieldError>
                                </Field>

                                <Field data-invalid={!!errors.owner_email}>
                                    <FieldLabel htmlFor="owner_email">
                                        Owner email
                                    </FieldLabel>
                                    <Input
                                        id="owner_email"
                                        name="owner_email"
                                        type="email"
                                        autoComplete="email"
                                        aria-invalid={!!errors.owner_email}
                                    />
                                    <FieldError>
                                        {errors.owner_email}
                                    </FieldError>
                                </Field>

                                <FieldSet>
                                    <FieldLegend>Account setup</FieldLegend>
                                    <RadioGroup
                                        name="setup_method"
                                        value={setupMethod}
                                        onValueChange={setSetupMethod}
                                    >
                                        {setupMethods.map((option) => (
                                            <FieldLabel
                                                key={option.value}
                                                htmlFor={`setup_method_${option.value}`}
                                            >
                                                <Field orientation="horizontal">
                                                    <RadioGroupItem
                                                        id={`setup_method_${option.value}`}
                                                        value={option.value}
                                                    />
                                                    <FieldContent>
                                                        <span className="text-sm font-medium">
                                                            {option.label}
                                                        </span>
                                                        <FieldDescription>
                                                            {option.description}
                                                        </FieldDescription>
                                                    </FieldContent>
                                                </Field>
                                            </FieldLabel>
                                        ))}
                                    </RadioGroup>
                                    <FieldError>
                                        {errors.setup_method}
                                    </FieldError>
                                </FieldSet>

                                {setupMethod === 'initial_password' && (
                                    <>
                                        <Field data-invalid={!!errors.password}>
                                            <FieldLabel htmlFor="password">
                                                Initial password
                                            </FieldLabel>
                                            <PasswordInput
                                                id="password"
                                                name="password"
                                                autoComplete="new-password"
                                                passwordrules={passwordRules}
                                                aria-invalid={!!errors.password}
                                            />
                                            <FieldDescription>
                                                Share this password with the
                                                owner separately. It will not be
                                                emailed.
                                            </FieldDescription>
                                            <FieldError>
                                                {errors.password}
                                            </FieldError>
                                        </Field>

                                        <Field>
                                            <FieldLabel htmlFor="password_confirmation">
                                                Confirm initial password
                                            </FieldLabel>
                                            <PasswordInput
                                                id="password_confirmation"
                                                name="password_confirmation"
                                                autoComplete="new-password"
                                                passwordrules={passwordRules}
                                            />
                                        </Field>

                                        <Field
                                            orientation="horizontal"
                                            data-invalid={
                                                !!errors.verify_owner_email
                                            }
                                        >
                                            <FieldContent>
                                                <FieldLabel htmlFor="verify_owner_email">
                                                    Mark owner email as verified
                                                </FieldLabel>
                                                <FieldDescription>
                                                    Use only after confirming
                                                    that the owner controls this
                                                    address. No verification
                                                    email will be sent.
                                                </FieldDescription>
                                                <FieldError>
                                                    {errors.verify_owner_email}
                                                </FieldError>
                                            </FieldContent>
                                            <Switch
                                                id="verify_owner_email"
                                                name="verify_owner_email"
                                            />
                                        </Field>
                                    </>
                                )}
                            </FieldGroup>

                            <SheetFooter>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    focusableWhenDisabled
                                >
                                    {processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Create property
                                </Button>
                            </SheetFooter>
                        </>
                    )}
                </Form>
            </SheetContent>
        </Sheet>
    );
}
