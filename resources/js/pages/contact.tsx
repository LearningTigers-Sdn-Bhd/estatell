import { Form, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, LockKeyhole } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Navbar } from '@/components/landing/navbar';
import { PageMeta } from '@/components/landing/seo';
import { Container } from '@/components/landing/ui';
import { CountrySelect } from '@/components/pms/country-select';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { Stepper } from '@/components/pms/stepper';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { contact, home, privacy, terms } from '@/routes';
import { store } from '@/routes/contact';

type Props = {
    sent: boolean;
    departments: EnumOption[];
    interests: EnumOption[];
    propertyTypes: EnumOption[];
    timelines: EnumOption[];
    countries: EnumOption[];
};

const description =
    'Share a few details and what you need. The Estatell team will get back to you.';

const steps = [
    {
        label: 'Needs',
        title: 'What do you need?',
        hint: 'Pick everything you would like priced.',
        greeting: 'Welcome! How can we help?',
        fields: ['interests', 'timeline', 'current_system'],
    },
    {
        label: 'Property',
        title: 'Tell us about your property.',
        hint: 'So the quote fits its size.',
        greeting: 'Lovely! Where do you host?',
        fields: [
            'property_type',
            'hotel_name',
            'room_count',
            'location_count',
            'country_code',
            'location',
        ],
    },
    {
        label: 'Contact',
        title: 'How do we reach you?',
        hint: 'Last step. We’ll reply by email or phone.',
        greeting: 'Almost done!',
        fields: [
            'name',
            'email',
            'phone',
            'department',
            'job_title',
            'message',
            'website',
        ],
    },
];

type FieldProps = {
    id: string;
    label: string;
    error?: string;
    required?: boolean;
    className?: string;
    children: ReactNode;
};

function FormField({
    id,
    label,
    error,
    required = false,
    className,
    children,
}: FieldProps) {
    return (
        <div className={cn('grid min-w-0 content-start gap-2', className)}>
            <Label htmlFor={id}>
                {label}
                {!required && (
                    <span className="font-normal text-foreground/60">
                        (optional)
                    </span>
                )}
            </Label>
            {children}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

type TextFieldProps = Omit<ComponentProps<typeof Input>, 'id' | 'name'> & {
    name: string;
    label: string;
    error?: string;
};

function TextField({
    name,
    label,
    error,
    required,
    className,
    ...input
}: TextFieldProps) {
    return (
        <FormField
            id={name}
            label={label}
            error={error}
            required={required}
            className={className}
        >
            <Input
                id={name}
                name={name}
                required={required}
                aria-invalid={!!error}
                aria-describedby={error ? `${name}-error` : undefined}
                className="h-11"
                {...input}
            />
        </FormField>
    );
}

export default function Contact({
    sent,
    departments,
    interests,
    propertyTypes,
    timelines,
    countries,
}: Props) {
    const [country, setCountry] = useState('MY');
    const [step, setStep] = useState(0);
    const [missing, setMissing] = useState<Record<string, string>>({});
    const heading = useRef<HTMLHeadingElement>(null);
    const openedStep = useRef(0);

    useEffect(() => {
        if (openedStep.current !== step) {
            openedStep.current = step;
            heading.current?.focus();
        }
    }, [step]);

    /** Checks the open step only. The browser checks the inputs; the pickers have no native check, so they are read here. */
    function next(form: HTMLFormElement) {
        const data = new FormData(form);
        const found: Record<string, string> = {};

        if (step === 0 && !data.has('interests[]')) {
            found.interests = 'Pick at least one.';
        }

        if (step === 1 && !data.get('property_type')) {
            found.property_type = 'Pick a property type.';
        }

        if (step === 1 && !data.get('country_code')) {
            found.country_code = 'Pick a country.';
        }

        setMissing(found);

        const inputs = form.querySelectorAll<HTMLInputElement>(
            `[data-step="${step}"] input`,
        );
        const valid = [...inputs].every((input) => input.reportValidity());

        if (valid && Object.keys(found).length === 0) {
            setStep(step + 1);
        }
    }

    return (
        <>
            <PageMeta
                title="Contact Us"
                description={description}
                path="/contact"
            />
            <Navbar />
            <main
                id="top"
                tabIndex={-1}
                className="bg-muted/40 text-foreground lg:flex lg:min-h-svh lg:items-center"
            >
                <Container className="pt-28 pb-10 lg:pt-24 lg:pb-6">
                    <Link
                        href={home()}
                        className="mb-6 inline-flex min-h-11 items-center gap-2 text-sm text-foreground/70 transition-colors hover:text-primary lg:hidden"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Back to Estatell
                    </Link>
                    <div className="grid items-center gap-8 lg:grid-cols-2 lg:gap-12">
                        <header className="min-w-0">
                            <p className="text-xs font-semibold tracking-widest text-foreground/70 uppercase">
                                Contact us
                            </p>
                            <h1 className="mt-4 max-w-lg text-4xl leading-tight font-medium tracking-tighter text-balance sm:text-5xl">
                                Good hospitality starts with a conversation.
                            </h1>
                            <p className="mt-4 max-w-md text-base leading-relaxed text-foreground/70 sm:text-lg">
                                Tell us about your property. We’ll help you find
                                a simpler way to run it.
                            </p>
                            <div className="relative mx-auto mt-5 max-w-56 max-lg:hidden">
                                <div
                                    aria-hidden="true"
                                    className="absolute inset-x-4 top-12 bottom-8 rounded-full bg-primary/10"
                                />
                                <div className="relative ml-auto flex w-fit max-w-56 items-start gap-2 rounded-2xl rounded-bl-sm border border-border bg-card px-4 py-3 text-sm leading-relaxed shadow-sm motion-safe:animate-in motion-safe:duration-700 motion-safe:fade-in motion-safe:slide-in-from-bottom-2">
                                    <p>
                                        {sent
                                            ? 'Thank you! Our team will be in touch.'
                                            : steps[step].greeting}
                                    </p>
                                </div>
                                <img
                                    src="/images/landing/contact-concierge.webp"
                                    alt="A friendly hotel concierge waving hello from the reception desk"
                                    width={900}
                                    height={900}
                                    fetchPriority="high"
                                    className="relative mt-2 h-auto w-full"
                                />
                            </div>
                            <p className="mt-3 hidden text-center text-sm text-foreground/60 lg:block">
                                Made for the people behind every great stay.
                            </p>
                        </header>
                        <section
                            aria-labelledby="enquiry-heading"
                            className="min-w-0 rounded-3xl border border-border bg-card p-5 shadow-sm sm:p-6"
                        >
                            {sent ? (
                                <div
                                    role="status"
                                    className="flex flex-col items-center gap-5 px-2 py-10 text-center sm:py-12"
                                >
                                    <span className="flex size-16 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <Check
                                            className="size-8"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <h2
                                        id="enquiry-heading"
                                        className="max-w-sm text-2xl font-medium tracking-tight sm:text-3xl"
                                    >
                                        Thank you for getting in touch.
                                    </h2>
                                    <p className="max-w-sm text-base leading-relaxed text-foreground/70">
                                        Your enquiry is with our team. We’ll
                                        reply by email or call the number you
                                        provided.
                                    </p>
                                    <Link
                                        href={home()}
                                        className="mt-1 inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary underline underline-offset-4 hover:text-foreground"
                                    >
                                        Back to Estatell
                                    </Link>
                                </div>
                            ) : (
                                <>
                                    <Stepper
                                        steps={steps.map(({ label }) => label)}
                                        current={step}
                                        label="Enquiry steps"
                                    />
                                    <h2
                                        id="enquiry-heading"
                                        ref={heading}
                                        tabIndex={-1}
                                        className="mt-5 text-2xl font-medium tracking-tight outline-none sm:text-3xl"
                                    >
                                        {steps[step].title}
                                    </h2>
                                    <p className="mt-1 mb-5 text-sm leading-relaxed text-foreground/70">
                                        {steps[step].hint}
                                    </p>
                                    <Form
                                        {...store.form()}
                                        disableWhileProcessing
                                        onChange={() => setMissing({})}
                                        onError={(errors) => {
                                            setMissing({});
                                            const failed = steps.findIndex(
                                                ({ fields }) =>
                                                    Object.keys(errors).some(
                                                        (key) =>
                                                            fields.includes(
                                                                key.split(
                                                                    '.',
                                                                )[0],
                                                            ),
                                                    ),
                                            );

                                            if (failed >= 0) {
                                                setStep(failed);
                                            }
                                        }}
                                    >
                                        {({
                                            processing,
                                            errors: serverErrors,
                                        }) => {
                                            const errors: Partial<
                                                Record<string, string>
                                            > = { ...serverErrors, ...missing };

                                            return (
                                                <div className="grid gap-6">
                                                    <fieldset
                                                        data-step={0}
                                                        hidden={step !== 0}
                                                        aria-labelledby="enquiry-heading"
                                                        className="min-w-0 sm:min-h-80"
                                                    >
                                                        <div className="grid grid-cols-2 gap-2">
                                                            {interests.map(
                                                                (interest) => (
                                                                    <Label
                                                                        key={
                                                                            interest.value
                                                                        }
                                                                        className="min-h-11 cursor-pointer rounded-lg border border-border px-3 py-2 leading-snug font-normal hyphens-auto has-data-checked:border-primary has-data-checked:bg-primary/5"
                                                                    >
                                                                        <Checkbox
                                                                            name="interests[]"
                                                                            value={
                                                                                interest.value
                                                                            }
                                                                            aria-invalid={
                                                                                !!errors.interests
                                                                            }
                                                                        />
                                                                        {
                                                                            interest.label
                                                                        }
                                                                    </Label>
                                                                ),
                                                            )}
                                                        </div>
                                                        <InputError
                                                            id="interests-error"
                                                            className="mt-2"
                                                            message={
                                                                errors.interests
                                                            }
                                                        />
                                                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                                            <FormField
                                                                id="timeline"
                                                                label="When to go live"
                                                                error={
                                                                    errors.timeline
                                                                }
                                                            >
                                                                <EnumSelect
                                                                    id="timeline"
                                                                    name="timeline"
                                                                    options={
                                                                        timelines
                                                                    }
                                                                    placeholder="Select…"
                                                                    aria-invalid={
                                                                        !!errors.timeline
                                                                    }
                                                                    className="h-11! w-full"
                                                                />
                                                            </FormField>
                                                            <TextField
                                                                name="current_system"
                                                                label="Current system"
                                                                placeholder="e.g. Excel, another PMS"
                                                                maxLength={150}
                                                                error={
                                                                    errors.current_system
                                                                }
                                                            />
                                                        </div>
                                                    </fieldset>
                                                    <fieldset
                                                        data-step={1}
                                                        hidden={step !== 1}
                                                        aria-labelledby="enquiry-heading"
                                                        className="min-w-0 sm:min-h-80"
                                                    >
                                                        <div className="grid gap-4 sm:grid-cols-2">
                                                            <FormField
                                                                id="property_type"
                                                                label="Property type"
                                                                required
                                                                error={
                                                                    errors.property_type
                                                                }
                                                            >
                                                                <EnumSelect
                                                                    id="property_type"
                                                                    name="property_type"
                                                                    options={
                                                                        propertyTypes
                                                                    }
                                                                    placeholder="Select…"
                                                                    aria-invalid={
                                                                        !!errors.property_type
                                                                    }
                                                                    className="h-11! w-full"
                                                                />
                                                            </FormField>
                                                            <TextField
                                                                name="hotel_name"
                                                                label="Property name"
                                                                autoComplete="organization"
                                                                placeholder="e.g. The Riverside Hotel"
                                                                maxLength={150}
                                                                required
                                                                error={
                                                                    errors.hotel_name
                                                                }
                                                            />
                                                            <TextField
                                                                name="room_count"
                                                                label="Number of rooms / units"
                                                                type="number"
                                                                inputMode="numeric"
                                                                min={1}
                                                                max={9999}
                                                                placeholder="e.g. 24"
                                                                required
                                                                error={
                                                                    errors.room_count
                                                                }
                                                            />
                                                            <TextField
                                                                name="location_count"
                                                                label="Number of locations"
                                                                type="number"
                                                                inputMode="numeric"
                                                                min={1}
                                                                max={9999}
                                                                placeholder="e.g. 1"
                                                                required
                                                                error={
                                                                    errors.location_count
                                                                }
                                                            />
                                                            <FormField
                                                                id="country_code"
                                                                label="Country"
                                                                required
                                                                error={
                                                                    errors.country_code
                                                                }
                                                            >
                                                                <CountrySelect
                                                                    id="country_code"
                                                                    name="country_code"
                                                                    value={
                                                                        country
                                                                    }
                                                                    onValueChange={
                                                                        setCountry
                                                                    }
                                                                    options={
                                                                        countries
                                                                    }
                                                                    invalid={
                                                                        !!errors.country_code
                                                                    }
                                                                    className="h-11"
                                                                />
                                                            </FormField>
                                                            <TextField
                                                                name="location"
                                                                label="State / city"
                                                                placeholder="e.g. Kuching, Sarawak"
                                                                maxLength={255}
                                                                error={
                                                                    errors.location
                                                                }
                                                            />
                                                        </div>
                                                    </fieldset>
                                                    <fieldset
                                                        data-step={2}
                                                        hidden={step !== 2}
                                                        aria-labelledby="enquiry-heading"
                                                        className="min-w-0 sm:min-h-80"
                                                    >
                                                        <div className="grid gap-4 sm:grid-cols-2">
                                                            <TextField
                                                                name="name"
                                                                label="Your name"
                                                                autoComplete="name"
                                                                maxLength={120}
                                                                required
                                                                error={
                                                                    errors.name
                                                                }
                                                                className="sm:col-span-2"
                                                            />
                                                            <TextField
                                                                name="email"
                                                                label="Email address"
                                                                type="email"
                                                                autoComplete="email"
                                                                placeholder="you@yourproperty.com"
                                                                maxLength={255}
                                                                required
                                                                error={
                                                                    errors.email
                                                                }
                                                            />
                                                            <TextField
                                                                name="phone"
                                                                label="Mobile number"
                                                                type="tel"
                                                                autoComplete="tel"
                                                                placeholder="e.g. +60 12 345 6789"
                                                                maxLength={30}
                                                                required
                                                                error={
                                                                    errors.phone
                                                                }
                                                            />
                                                            <FormField
                                                                id="department"
                                                                label="Department"
                                                                required
                                                                error={
                                                                    errors.department
                                                                }
                                                            >
                                                                <EnumSelect
                                                                    id="department"
                                                                    name="department"
                                                                    options={
                                                                        departments
                                                                    }
                                                                    placeholder="Select…"
                                                                    aria-invalid={
                                                                        !!errors.department
                                                                    }
                                                                    className="h-11! w-full"
                                                                />
                                                            </FormField>
                                                            <TextField
                                                                name="job_title"
                                                                label="Job title"
                                                                autoComplete="organization-title"
                                                                placeholder="e.g. General Manager"
                                                                maxLength={120}
                                                                required
                                                                error={
                                                                    errors.job_title
                                                                }
                                                            />
                                                            <FormField
                                                                id="message"
                                                                label="Remarks and message"
                                                                error={
                                                                    errors.message
                                                                }
                                                                className="sm:col-span-2"
                                                            >
                                                                <Textarea
                                                                    id="message"
                                                                    name="message"
                                                                    rows={2}
                                                                    maxLength={
                                                                        2000
                                                                    }
                                                                    placeholder="Anything that helps us quote: number of doors, deadlines, questions"
                                                                    aria-invalid={
                                                                        !!errors.message
                                                                    }
                                                                    aria-describedby={
                                                                        errors.message
                                                                            ? 'message-error'
                                                                            : undefined
                                                                    }
                                                                />
                                                            </FormField>
                                                        </div>
                                                    </fieldset>

                                                    {/* Honeypot: people never see it, bots fill it. */}
                                                    <div
                                                        aria-hidden="true"
                                                        className="hidden"
                                                    >
                                                        <label htmlFor="website">
                                                            Leave this empty
                                                        </label>
                                                        <input
                                                            id="website"
                                                            name="website"
                                                            type="text"
                                                            tabIndex={-1}
                                                            autoComplete="off"
                                                        />
                                                    </div>
                                                    <InputError
                                                        message={errors.website}
                                                    />

                                                    <div className="flex gap-3">
                                                        {step > 0 && (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="lg"
                                                                className="h-12 rounded-xl px-3 sm:px-5"
                                                                disabled={
                                                                    processing
                                                                }
                                                                onClick={() =>
                                                                    setStep(
                                                                        step -
                                                                            1,
                                                                    )
                                                                }
                                                            >
                                                                <ArrowLeft
                                                                    className="size-4"
                                                                    aria-hidden="true"
                                                                />
                                                                Back
                                                            </Button>
                                                        )}
                                                        {step <
                                                        steps.length - 1 ? (
                                                            <Button
                                                                key="next"
                                                                type="button"
                                                                size="lg"
                                                                className="ml-auto h-12 rounded-xl px-4 sm:min-w-36 sm:px-6"
                                                                onClick={(
                                                                    event,
                                                                ) =>
                                                                    event
                                                                        .currentTarget
                                                                        .form &&
                                                                    next(
                                                                        event
                                                                            .currentTarget
                                                                            .form,
                                                                    )
                                                                }
                                                            >
                                                                Continue
                                                                <ArrowRight
                                                                    className="size-4"
                                                                    aria-hidden="true"
                                                                />
                                                            </Button>
                                                        ) : (
                                                            <Button
                                                                key="send"
                                                                type="submit"
                                                                size="lg"
                                                                className="ml-auto h-12 rounded-xl px-4 sm:min-w-36 sm:px-6"
                                                                disabled={
                                                                    processing
                                                                }
                                                                focusableWhenDisabled
                                                            >
                                                                {processing && (
                                                                    <Spinner data-icon="inline-start" />
                                                                )}
                                                                Send enquiry
                                                                <ArrowRight
                                                                    className="size-4"
                                                                    aria-hidden="true"
                                                                />
                                                            </Button>
                                                        )}
                                                    </div>
                                                    {step ===
                                                        steps.length - 1 && (
                                                        <p className="flex items-start justify-center gap-2 text-xs leading-relaxed text-foreground/60">
                                                            <LockKeyhole
                                                                className="mt-0.5 size-3.5 shrink-0"
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                We’ll use your
                                                                details to
                                                                respond to your
                                                                enquiry. Read
                                                                our{' '}
                                                                <Link
                                                                    href={privacy()}
                                                                    className="underline underline-offset-4 hover:text-foreground"
                                                                >
                                                                    Privacy
                                                                    Policy
                                                                </Link>
                                                                .
                                                            </span>
                                                        </p>
                                                    )}
                                                </div>
                                            );
                                        }}
                                    </Form>
                                </>
                            )}
                        </section>
                    </div>
                </Container>
            </main>

            <footer className="dark bg-background pt-10 pb-[calc(2.5rem+env(safe-area-inset-bottom))] text-foreground sm:py-14">
                <Container>
                    <div className="flex flex-col gap-8 border-b border-border pb-8 sm:flex-row sm:items-center sm:justify-between">
                        <Link
                            href={home()}
                            className="inline-flex min-h-11 w-fit items-center font-archivo-black text-3xl font-normal tracking-tighter"
                        >
                            Estatell
                        </Link>
                        <nav
                            aria-label="Legal"
                            className="flex flex-wrap gap-x-6 gap-y-2 text-sm"
                        >
                            <Link
                                href={contact()}
                                aria-current="page"
                                className="inline-flex min-h-11 items-center text-chart-1"
                            >
                                Contact Us
                            </Link>
                            <Link
                                href={terms()}
                                className="inline-flex min-h-11 items-center text-foreground/75 hover:text-chart-1"
                            >
                                Terms and Conditions
                            </Link>
                            <Link
                                href={privacy()}
                                className="inline-flex min-h-11 items-center text-foreground/75 hover:text-chart-1"
                            >
                                Privacy Policy
                            </Link>
                        </nav>
                    </div>
                </Container>
            </footer>
        </>
    );
}
