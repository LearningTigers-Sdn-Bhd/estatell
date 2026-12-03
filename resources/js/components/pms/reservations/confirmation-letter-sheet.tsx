import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowUpRight,
    Download,
    FileText,
    Printer,
    SlidersHorizontal,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmationLetterPreview } from '@/components/pms/confirmation-letter-preview';
import { DocumentPreviewSheet } from '@/components/pms/document-preview-sheet';
import { EnumSelect } from '@/components/pms/enum-select';
import { shownLetterBlocks } from '@/components/pms/reservations/confirmation-letter-blocks';
import type { LetterEdit } from '@/components/pms/reservations/confirmation-letter-blocks';
import { FooterQuestion } from '@/components/pms/footer-question';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Button, buttonVariants } from '@/components/ui/button';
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
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { useAutoSave } from '@/hooks/use-auto-save';
import { confirmationLetter } from '@/routes/reservations';
import { destroy, update } from '@/routes/reservations/confirmation-letter';
import { store as storeTemplate } from '@/routes/reservations/confirmation-letter/template';
import { letters } from '@/routes/settings/confirmation-letter';

type Reservation = App.Data.Reservations.ReservationData;
type Letter = App.Data.Reservations.ConfirmationLetterSheetData;

type Tab = 'text' | 'show';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservation: Reservation;
    /** The optional `confirmationLetter` prop. Null when no unit is live. */
    letter?: Letter | null;
};

/** A save keeps the letter prop: the sheet's own copy is the truth while it is open. */
const SAVE_ONLY = ['confirmationLetterLanguages'];

const TYPING_DELAY = 600;

const SHEET_TITLE = 'Confirmation letter';

function SwitchField({
    id,
    label,
    description,
    checked,
    onChange,
}: {
    id: string;
    label: string;
    description: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    return (
        <Field orientation="horizontal" className="items-start">
            <Switch
                id={id}
                checked={checked}
                onCheckedChange={onChange}
                className="mt-0.5"
            />
            <FieldContent>
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
                <FieldDescription>{description}</FieldDescription>
            </FieldContent>
        </Field>
    );
}

/** The name of the new letter, inline at the top of the fields column. */
function SaveAsLetterForm({
    reservationId,
    locale,
    flush,
    onSaved,
    onCancel,
}: {
    reservationId: number;
    locale: string;
    flush: () => Promise<boolean>;
    onSaved: () => void;
    onCancel: () => void;
}) {
    const form = useForm({ locale, name: '' });

    const submit = async () => {
        if (!(await flush())) {
            return;
        }

        form.post(storeTemplate.url({ reservation: reservationId }), {
            only: SAVE_ONLY,
            preserveScroll: true,
            preserveState: true,
            onSuccess: onSaved,
        });
    };

    return (
        <form
            className="flex flex-col gap-3 rounded-lg border p-3"
            onSubmit={(event) => {
                event.preventDefault();
                void submit();
            }}
        >
            <Field>
                <FieldLabel htmlFor="letter-name">New letter name</FieldLabel>
                <Input
                    id="letter-name"
                    autoFocus
                    required
                    maxLength={100}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!form.errors.name}
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            <div className="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onCancel}
                >
                    Cancel
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    disabled={form.processing}
                    focusableWhenDisabled
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    Save
                </Button>
            </div>
        </form>
    );
}

const toEdit = (letter?: Letter | null): LetterEdit => ({
    body: letter?.body ?? '',
    showRecipient: letter?.showRecipient ?? true,
    showPrices: letter?.showPrices ?? true,
    showCancellationPolicy: letter?.showCancellationPolicy ?? true,
    showPaymentDetails: letter?.showPaymentDetails ?? true,
});

/** The switches this booking's letter offers, in the order the parts print. A part the Layout hides has none. */
const offeredSwitches = (letter: Letter) =>
    [
        {
            legend: 'Above the letter',
            switches: [
                {
                    name: 'showRecipient' as const,
                    offered: letter.offersRecipientSwitch,
                    label: 'Recipient',
                    description: "The booker's name and address.",
                },
            ],
        },
        {
            legend: 'Your booking',
            switches: [
                {
                    name: 'showPrices' as const,
                    offered: letter.offersPricesSwitch,
                    label: 'Prices',
                    description: 'The total, the deposit and the balance.',
                },
            ],
        },
        {
            legend: 'After the letter',
            switches: [
                {
                    name: 'showCancellationPolicy' as const,
                    offered: letter.offersCancellationPolicySwitch,
                    label: 'Cancellation policy',
                    description: 'The cancellation and no-show policy texts.',
                },
                {
                    name: 'showPaymentDetails' as const,
                    offered: letter.offersPaymentDetailsSwitch,
                    label: 'Payment details',
                    description: 'The bank accounts and payment notes.',
                },
            ],
        },
    ]
        .map((group) => ({
            ...group,
            switches: group.switches.filter((item) => item.offered),
        }))
        .filter((group) => group.switches.length > 0);

function LetterSheet({
    open,
    onOpenChange,
    reservation,
    letter: answer,
}: Props) {
    // The prop may still hold the letter of an earlier opening, so nothing shows before this opening's answer.
    const [loaded, setLoaded] = useState(false);
    const [loading, setLoading] = useState(true);
    const letter = loaded ? (answer ?? null) : null;
    const [server] = useState(() => toEdit());
    const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
    const [edited, setEdited] = useState(false);
    const [savedAsLetter, setSavedAsLetter] = useState(false);
    const [tab, setTab] = useState<Tab>('text');
    const [naming, setNaming] = useState(false);
    const [resetting, setResetting] = useState(false);
    // What to do once the user agrees to lose a change the server refused.
    const [leave, setLeave] = useState<(() => void) | null>(null);
    const form = useAutoSave(
        server,
        (value) => ({
            url: update.url({ reservation: reservation.id }),
            data: {
                locale: letter?.locale,
                body: value.body,
                show_recipient: value.showRecipient,
                show_prices: value.showPrices,
                show_cancellation_policy: value.showCancellationPolicy,
                show_payment_details: value.showPaymentDetails,
            },
        }),
        {
            only: SAVE_ONLY,
            keepLocal: {
                onSaved: () => {
                    setErrors({});
                    setEdited(true);
                },
                onRefused: (refused) =>
                    setErrors(
                        refused.body
                            ? { body: refused.body }
                            : { form: Object.values(refused)[0] },
                    ),
            },
        },
    );

    const load = (locale?: string) => {
        setLoading(true);
        router.reload({
            only: ['confirmationLetter'],
            data: locale ? { letter_locale: locale } : {},
            preserveUrl: true,
            onSuccess: (page) => {
                const next = page.props.confirmationLetter as Letter | null;

                form.reset(toEdit(next));
                setErrors({});
                setEdited(next?.edited ?? false);
                setNaming(false);
                setResetting(false);
                setLeave(null);
                setLoaded(true);
            },
            onFinish: () => setLoading(false),
        });
    };

    useEffect(() => {
        if (open) {
            load();
        }
        // Once per opening: the sheet remounts (by key) each time it opens.
    }, [open]);

    const change = (next: Partial<LetterEdit>, delay?: number) => {
        setLeave(null);
        form.change({ ...form.value, ...next }, { delay });
    };

    /** Saves first. A refused change stays on screen, and the footer asks before it is lost. */
    const saveThen = async (action: () => void) => {
        if (await form.flush()) {
            action();
        } else {
            setResetting(false);
            setLeave(() => action);
        }
    };

    const reset = async (locale: string) => {
        setResetting(false);
        await form.flush();

        router.delete(
            destroy.url({ reservation: reservation.id }, { query: { locale } }),
            {
                only: SAVE_ONLY,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => load(locale),
            },
        );
    };

    if (letter === null) {
        return (
            <DocumentPreviewSheet
                open={open}
                onOpenChange={onOpenChange}
                title={SHEET_TITLE}
                description={reservation.reference}
                loading={loading}
                errors={
                    loading
                        ? {}
                        : {
                              form: 'The letter could not be loaded. Close and try again.',
                          }
                }
                form={null}
                preview={null}
                footer={null}
            />
        );
    }

    const switchGroups = offeredSwitches(letter);
    const shown = shownLetterBlocks(letter, form.value);
    const unsaved = loading || form.pending || form.refused;
    const pdf = confirmationLetter.url(
        { reservation: reservation.id },
        { query: { locale: letter.locale } },
    );

    let footerStart: ReactNode;

    if (leave !== null) {
        footerStart = (
            <FooterQuestion
                question="The last change is not saved. Discard it?"
                confirmLabel="Discard"
                cancelLabel="Keep editing"
                onConfirm={leave}
                onCancel={() => setLeave(null)}
            />
        );
    } else if (resetting) {
        footerStart = (
            <FooterQuestion
                question="Reset this language?"
                confirmLabel="Reset"
                cancelLabel="Cancel"
                onConfirm={() => void reset(letter.locale)}
                onCancel={() => setResetting(false)}
            />
        );
    } else if (letter.canEdit) {
        footerStart = (
            <div className="flex flex-wrap gap-2">
                <Button
                    variant="ghost"
                    disabled={!edited || loading}
                    focusableWhenDisabled
                    onClick={() => setResetting(true)}
                >
                    Reset to template
                </Button>
                {letter.canSaveAsTemplate && (
                    <Button
                        variant="ghost"
                        disabled={!edited || unsaved}
                        focusableWhenDisabled
                        onClick={() => setNaming(true)}
                    >
                        Save as new letter
                    </Button>
                )}
            </div>
        );
    }

    return (
        <DocumentPreviewSheet
            open={open}
            onOpenChange={(next) =>
                next
                    ? onOpenChange(true)
                    : void saveThen(() => onOpenChange(false))
            }
            title={SHEET_TITLE}
            description={[
                reservation.reference,
                letter.placeholderValues.guest_name,
            ]
                .filter(Boolean)
                .join(' · ')}
            saving={letter.canEdit ? form.pending : undefined}
            errors={errors}
            loading={loading}
            form={
                <>
                    {naming && (
                        <SaveAsLetterForm
                            reservationId={reservation.id}
                            locale={letter.locale}
                            flush={form.flush}
                            onSaved={() => {
                                setSavedAsLetter(true);
                                load(letter.locale);
                            }}
                            onCancel={() => setNaming(false)}
                        />
                    )}
                    {savedAsLetter && (
                        <p className="text-sm text-muted-foreground">
                            The new letter is saved.{' '}
                            <Link
                                href={letters()}
                                className="inline-flex items-center gap-0.5 underline-offset-4 hover:underline"
                            >
                                Link room types to it
                                <ArrowUpRight className="size-3.5" />
                            </Link>
                        </p>
                    )}
                    <Field>
                        <FieldLabel htmlFor="letter-language">
                            Language
                        </FieldLabel>
                        <EnumSelect
                            id="letter-language"
                            name="letter_locale"
                            options={letter.locales}
                            value={letter.locale}
                            onValueChange={(locale) => {
                                if (locale !== letter.locale) {
                                    void saveThen(() => load(locale));
                                }
                            }}
                        />
                    </Field>
                    {letter.canEdit && (
                        <Tabs
                            value={switchGroups.length > 0 ? tab : 'text'}
                            onValueChange={(next) => setTab(next as Tab)}
                            className="flex-auto gap-4"
                        >
                            {switchGroups.length > 0 && (
                                <TabsList className="w-full">
                                    <TabsTrigger value="text">
                                        <FileText data-icon="inline-start" />
                                        Text
                                        {errors.body && (
                                            <span className="size-2 rounded-full bg-destructive">
                                                <span className="sr-only">
                                                    Has an error
                                                </span>
                                            </span>
                                        )}
                                    </TabsTrigger>
                                    <TabsTrigger value="show">
                                        <SlidersHorizontal data-icon="inline-start" />
                                        Show
                                    </TabsTrigger>
                                </TabsList>
                            )}
                            <TabsContent
                                value="text"
                                keepMounted
                                className="flex flex-auto flex-col"
                            >
                                <Field className="flex-auto">
                                    <FieldLabel htmlFor="letter-body">
                                        Letter text
                                    </FieldLabel>
                                    <Textarea
                                        id="letter-body"
                                        className="field-sizing-fixed min-h-80 flex-auto resize-none overflow-y-auto font-mono"
                                        value={form.value.body}
                                        onChange={(event) =>
                                            change(
                                                { body: event.target.value },
                                                TYPING_DELAY,
                                            )
                                        }
                                        aria-invalid={!!errors.body}
                                    />
                                    <FieldError>{errors.body}</FieldError>
                                    <FieldDescription>
                                        {letter.sourceName &&
                                            `From: ${letter.sourceName}. `}
                                        Placeholders:{' '}
                                        {Object.keys(letter.placeholderValues)
                                            .map((name) => `{{${name}}}`)
                                            .join(', ')}
                                        . Put {'{{booking_details}}'} on a line
                                        of its own where the booking details go.
                                    </FieldDescription>
                                </Field>
                            </TabsContent>
                            <TabsContent
                                value="show"
                                className="flex flex-col gap-6"
                            >
                                {switchGroups.map((group) => (
                                    <FieldSet key={group.legend}>
                                        <FieldLegend variant="label">
                                            {group.legend}
                                        </FieldLegend>
                                        {group.switches.map((item) => (
                                            <SwitchField
                                                key={item.name}
                                                id={`letter-${item.name}`}
                                                label={item.label}
                                                description={item.description}
                                                checked={form.value[item.name]}
                                                onChange={(checked) =>
                                                    change({
                                                        [item.name]: checked,
                                                    })
                                                }
                                            />
                                        ))}
                                    </FieldSet>
                                ))}
                            </TabsContent>
                        </Tabs>
                    )}
                </>
            }
            preview={
                <ConfirmationLetterPreview
                    look={letter.look}
                    title={letter.title}
                    reference={letter.reference}
                    date={letter.date}
                    propertyName={letter.propertyName}
                    recipient={shown.recipient}
                    body={form.value.body}
                    placeholderValues={letter.placeholderValues}
                    bookingHeading={letter.bookingHeading}
                    bookingRows={shown.bookingRows}
                    footer={shown.footer}
                />
            }
            footerStart={footerStart}
            footer={
                // The PDF prints the saved letter, so it waits for the last save.
                unsaved ? (
                    <>
                        <Button
                            variant="outline"
                            disabled
                            focusableWhenDisabled
                        >
                            <Download data-icon="inline-start" />
                            Download PDF
                        </Button>
                        <Button disabled focusableWhenDisabled>
                            <Printer data-icon="inline-start" />
                            Print
                        </Button>
                    </>
                ) : (
                    <>
                        <a
                            href={pdf}
                            download
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            <Download data-icon="inline-start" />
                            Download PDF
                        </a>
                        <a
                            href={pdf}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonVariants()}
                        >
                            <Printer data-icon="inline-start" />
                            Print
                        </a>
                    </>
                )
            }
        />
    );
}

/**
 * Check, edit and print a booking's confirmation letter. Edits are for this booking and save by themselves. Without
 * `reservations.manage` it is a preview to print. See docs/12-reservations/17-confirmation-letter.md#preview-sheet.
 */
export function ConfirmationLetterSheet(props: Props) {
    return <LetterSheet key={useFreshOnOpen(props.open)} {...props} />;
}
