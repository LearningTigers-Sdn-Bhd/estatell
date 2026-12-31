import { router, useForm } from '@inertiajs/react';
import { Ban, Download, Printer, Tablet } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { DocumentPreviewSheet } from '@/components/pms/document-preview-sheet';
import { EnumSelect } from '@/components/pms/enum-select';
import { FooterQuestion } from '@/components/pms/footer-question';
import { MyKadScanner } from '@/components/pms/mykad-scanner';
import { documentStyles } from '@/components/pms/print-styles';
import {
    cardPreviewLines,
    showsPrices,
} from '@/components/pms/registration-card/card-preview-lines';
import type { CardDraft } from '@/components/pms/registration-card/card-preview-lines';
import { IdentityDocumentFields } from '@/components/pms/registration-card/identity-document-fields';
import type { IdentityInput } from '@/components/pms/registration-card/identity-document-fields';
import { RegistrationCardPreview } from '@/components/pms/registration-card/registration-card-preview';
import { StatusBadge } from '@/components/pms/status-badge';
import { TermsPreview } from '@/components/pms/terms-preview';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupText,
    InputGroupTextarea,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useAutoSave } from '@/hooks/use-auto-save';
import { useCanCorrectMoney } from '@/hooks/use-is-impersonating';
import {
    blank,
    guest,
    pdf,
    update,
    voidMethod as voidCard,
} from '@/routes/registration';

type Sheet = App.Data.Registration.RegistrationCardSheetData;
type Errors = Partial<Record<string, string>>;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The guest whose card opens first. The Guest menu switches to another one inside the sheet. */
    unitGuestId: number | null;
    /** The optional `registrationCard` prop. */
    sheet?: Sheet | null;
};

/** A save keeps the card prop: the sheet's own copy is the truth while it is open. */
const SAVE_ONLY = ['tab'];

const TYPING_DELAY = 600;

const EMPTY_IDENTITY: IdentityInput = {
    type: 'mykad',
    number: '',
    issuing_country_code: '',
    expires_on: '',
};

const toDraft = (sheet?: Sheet | null): CardDraft => {
    const card = sheet?.card;

    return {
        documentId:
            card && card.cardDocumentId !== null
                ? String(card.cardDocumentId)
                : '',
        vehiclePlate: (card?.values.vehicle_plate as string | null) ?? '',
        remarks: (card?.values.remarks as string | null) ?? '',
        showPrices: sheet?.prices?.choice ?? null,
    };
};

const toPayload = (draft: CardDraft) => ({
    identity_document_id: draft.documentId,
    vehicle_plate: draft.vehiclePlate,
    remarks: draft.remarks,
    show_prices: draft.showPrices,
});

/** Asks the reason inline. The sheet is already the one overlay, so it cannot open an AlertDialog. */
function VoidForm({
    unitGuestId,
    onVoided,
    onCancel,
}: {
    unitGuestId: number;
    onVoided: () => void;
    onCancel: () => void;
}) {
    const form = useForm({ reason: '' });

    return (
        <form
            className="flex flex-col gap-3 rounded-lg border p-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(voidCard.url({ unitGuest: unitGuestId }), {
                    only: SAVE_ONLY,
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onVoided,
                });
            }}
        >
            <Field data-invalid={!!form.errors.reason}>
                <FieldLabel htmlFor="void-reason">
                    Why void this card?
                </FieldLabel>
                <Textarea
                    id="void-reason"
                    autoFocus
                    maxLength={250}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                />
                <FieldError>{form.errors.reason}</FieldError>
            </Field>
            <p className="text-sm text-muted-foreground">
                The card stays on record. A new card can then be signed.
            </p>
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
                    variant="destructive"
                    size="sm"
                    disabled={form.processing}
                    focusableWhenDisabled
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    Void card
                </Button>
            </div>
        </form>
    );
}

function CardSheet({ open, onOpenChange, unitGuestId, sheet: answer }: Props) {
    // The prop may still hold the card of an earlier opening, so nothing shows before this opening's answer.
    const [loaded, setLoaded] = useState(false);
    const [loading, setLoading] = useState(true);
    const sheet = loaded ? (answer ?? null) : null;
    const card = sheet?.card ?? null;
    const prices = sheet?.prices ?? null;
    const canCorrectMoney = useCanCorrectMoney();
    const [errors, setErrors] = useState<Errors>({});
    // A new ID is added only by its button. Saving it by itself would add half-typed numbers to the guest's profile.
    const [addingId, setAddingId] = useState(false);
    const [identity, setIdentity] = useState(EMPTY_IDENTITY);
    const [savingId, setSavingId] = useState(false);
    const [voiding, setVoiding] = useState(false);
    // What to do once the user agrees to lose a change that is not saved.
    const [leave, setLeave] = useState<(() => void) | null>(null);
    const [server] = useState(() => toDraft());
    const form = useAutoSave(
        server,
        (value) => ({
            url: update.url({ unitGuest: card?.unitGuestId ?? 0 }),
            data: toPayload(value),
        }),
        {
            only: SAVE_ONLY,
            keepLocal: {
                onSaved: () => setErrors({}),
                onRefused: setErrors,
            },
        },
    );

    const load = (guestId: number) => {
        setLoading(true);
        router.reload({
            only: ['registrationCard'],
            data: { card: guestId },
            preserveUrl: true,
            onSuccess: (page) => {
                const next = page.props.registrationCard as Sheet | null;

                form.reset(toDraft(next));
                setErrors({});
                setIdentity(EMPTY_IDENTITY);
                setAddingId(next?.card?.cardDocumentId === null);
                setVoiding(false);
                setLeave(null);
                setLoaded(true);
            },
            onFinish: () => setLoading(false),
        });
    };

    useEffect(() => {
        if (open && unitGuestId !== null) {
            load(unitGuestId);
        }
        // Once per opening: the sheet remounts (by key) each time it opens.
    }, [open, unitGuestId]);

    if (card === null) {
        return (
            <DocumentPreviewSheet
                open={open}
                onOpenChange={onOpenChange}
                title="Registration card"
                loading={loading}
                errors={
                    loading
                        ? {}
                        : {
                              form:
                                  sheet?.problem ??
                                  'The card could not be loaded. Close and try again.',
                          }
                }
                form={null}
                preview={null}
                footer={null}
            />
        );
    }

    const termsStyles = sheet?.look ? documentStyles(sheet.look) : null;
    const isDraft = card.status.value === 'draft';
    const shown = new Set(card.fields.map((field) => field.field));
    const word = (text: string) => card.labels[text] ?? text;
    const guests = sheet?.guests ?? [];
    const idTyped = addingId && identity.number !== '';
    const unsaved = loading || form.pending || form.refused || idTyped;
    const route = { unitGuest: card.unitGuestId };

    const change = (next: Partial<CardDraft>, delay?: number) => {
        setLeave(null);
        form.change({ ...form.value, ...next }, { delay });
    };

    const changeIdentity = (next: IdentityInput) => {
        setLeave(null);
        setIdentity(next);
    };

    /** Saves first. What is not saved stays on screen, and the footer asks before it is lost. */
    const saveThen = async (action: () => void) => {
        if ((await form.flush()) && !idTyped) {
            action();
        } else {
            setLeave(() => action);
        }
    };

    const addId = async () => {
        if (!(await form.flush())) {
            return;
        }

        router.put(
            update.url(route),
            { ...toPayload(form.value), identity_document_id: '', identity },
            {
                only: SAVE_ONLY,
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSavingId(true),
                onError: setErrors,
                onSuccess: () => load(card.unitGuestId),
                onFinish: () => setSavingId(false),
            },
        );
    };

    let fields: ReactNode = null;

    if (!isDraft) {
        fields = (
            <p className="text-sm text-muted-foreground">
                Signed by {card.signerName}
                {card.signedAt && (
                    <> on {new Date(card.signedAt).toLocaleString('en-GB')}</>
                )}
                . A signed card cannot be changed.
            </p>
        );
    } else {
        fields = (
            <>
                <h4 className="text-sm font-medium">Before handing over</h4>
                {shown.has('identity_document') && (
                    <>
                        <MyKadScanner
                            onScan={(scan) => {
                                setAddingId(true);
                                changeIdentity({
                                    type: 'mykad',
                                    number: scan.formatted_ic || scan.ic_number,
                                    issuing_country_code: 'MY',
                                    expires_on: '',
                                });
                            }}
                        />
                        <IdentityDocumentFields
                            documents={card.documents}
                            documentId={addingId ? '' : form.value.documentId}
                            identity={identity}
                            onDocumentChange={(documentId) => {
                                setAddingId(documentId === '');

                                if (documentId !== '') {
                                    setIdentity(EMPTY_IDENTITY);
                                    change({ documentId });
                                }
                            }}
                            onIdentityChange={changeIdentity}
                            identityTypes={sheet?.identityTypes ?? []}
                            countries={sheet?.countries ?? []}
                            errors={errors}
                            label="ID document"
                        />
                        {addingId && (
                            <Button
                                type="button"
                                variant="outline"
                                className="self-end"
                                disabled={!idTyped || savingId || loading}
                                focusableWhenDisabled
                                onClick={() => void addId()}
                            >
                                {savingId && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Add ID
                            </Button>
                        )}
                    </>
                )}
                {shown.has('vehicle_plate') && (
                    <Field data-invalid={!!errors.vehicle_plate}>
                        <FieldLabel htmlFor="card-vehicle_plate">
                            Vehicle plate
                        </FieldLabel>
                        <Input
                            id="card-vehicle_plate"
                            placeholder="WXY 1234"
                            value={form.value.vehiclePlate}
                            onChange={(event) =>
                                change(
                                    { vehiclePlate: event.target.value },
                                    TYPING_DELAY,
                                )
                            }
                            aria-invalid={!!errors.vehicle_plate}
                        />
                        <FieldError>{errors.vehicle_plate}</FieldError>
                    </Field>
                )}
                {shown.has('remarks') && (
                    <Field data-invalid={!!errors.remarks}>
                        <FieldLabel htmlFor="card-remarks">Remarks</FieldLabel>
                        <InputGroup>
                            <InputGroupTextarea
                                id="card-remarks"
                                value={form.value.remarks}
                                onChange={(event) =>
                                    change(
                                        { remarks: event.target.value },
                                        TYPING_DELAY,
                                    )
                                }
                                maxLength={500}
                                rows={3}
                                placeholder="Requests or notes about the stay"
                                aria-invalid={!!errors.remarks}
                            />
                            <InputGroupAddon
                                align="block-end"
                                className="justify-end"
                            >
                                <InputGroupText className="tabular-nums">
                                    {form.value.remarks.length}/500
                                </InputGroupText>
                            </InputGroupAddon>
                        </InputGroup>
                        <FieldError>{errors.remarks}</FieldError>
                    </Field>
                )}
                {prices && (
                    <Field
                        orientation="horizontal"
                        className="items-start"
                        data-disabled={prices.lines.length === 0}
                    >
                        <Switch
                            id="card-show_prices"
                            className="mt-0.5"
                            checked={
                                prices.lines.length > 0 &&
                                showsPrices(form.value, prices)
                            }
                            disabled={prices.lines.length === 0}
                            onCheckedChange={(showPrices) =>
                                change({ showPrices })
                            }
                        />
                        <FieldContent>
                            <FieldLabel htmlFor="card-show_prices">
                                Show prices
                            </FieldLabel>
                            <FieldDescription>
                                {prices.lines.length === 0
                                    ? 'Prices are off for every card, in Settings › Registration card › Layout.'
                                    : 'Changes only this card.'}
                            </FieldDescription>
                            <FieldError>{errors.show_prices}</FieldError>
                        </FieldContent>
                    </Field>
                )}
            </>
        );
    }

    let footer: ReactNode;

    if (!isDraft) {
        footer = (
            <a href={pdf.url(route)} className={buttonVariants()}>
                <Download data-icon="inline-start" />
                Download PDF
            </a>
        );
    } else if (unsaved) {
        // Both open the saved card, so they wait for the last save.
        footer = (
            <>
                <Button variant="outline" disabled focusableWhenDisabled>
                    <Printer data-icon="inline-start" />
                    Print
                </Button>
                <Button disabled focusableWhenDisabled>
                    <Tablet data-icon="inline-start" />
                    Hand to guest
                </Button>
            </>
        );
    } else {
        footer = (
            <>
                <a
                    href={blank.url(route, { query: { locale: card.locale } })}
                    target="_blank"
                    rel="noreferrer"
                    className={buttonVariants({ variant: 'outline' })}
                >
                    <Printer data-icon="inline-start" />
                    Print
                </a>
                <a
                    href={guest.url(route)}
                    target="_blank"
                    rel="noreferrer"
                    className={buttonVariants()}
                >
                    <Tablet data-icon="inline-start" />
                    Hand to guest
                </a>
            </>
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
            title={card.guestName}
            badge={<StatusBadge status={card.status} />}
            description={[card.unitLabel, card.number]
                .filter(Boolean)
                .join(' · ')}
            saving={isDraft ? form.pending : undefined}
            errors={errors}
            loading={loading}
            form={
                <>
                    {guests.length > 1 && (
                        <Field>
                            <FieldLabel htmlFor="card-guest">Guest</FieldLabel>
                            <EnumSelect
                                id="card-guest"
                                name="card"
                                options={guests}
                                value={String(card.unitGuestId)}
                                onValueChange={(guestId) => {
                                    if (guestId !== String(card.unitGuestId)) {
                                        void saveThen(() =>
                                            load(Number(guestId)),
                                        );
                                    }
                                }}
                            />
                        </Field>
                    )}
                    {voiding && (
                        <VoidForm
                            unitGuestId={card.unitGuestId}
                            onVoided={() => load(card.unitGuestId)}
                            onCancel={() => setVoiding(false)}
                        />
                    )}
                    {fields}
                </>
            }
            preview={
                sheet?.look &&
                termsStyles && (
                    <RegistrationCardPreview
                        look={sheet.look}
                        header={sheet.header}
                        propertyName={sheet.propertyName}
                        number={card.number}
                        {...cardPreviewLines(card, form.value, prices)}
                        terms={
                            <TermsPreview
                                body={card.termsText}
                                values={{}}
                                ticks={card.signedTicks ?? []}
                                styles={{
                                    text: termsStyles.terms,
                                    heading: termsStyles.termsHeading,
                                }}
                            />
                        }
                        signer={isDraft ? null : card.signerName}
                        word={word}
                    />
                )
            }
            footerStart={
                leave !== null ? (
                    <FooterQuestion
                        question="The last change is not saved. Discard it?"
                        confirmLabel="Discard"
                        cancelLabel="Keep editing"
                        onConfirm={leave}
                        onCancel={() => setLeave(null)}
                    />
                ) : (
                    card.canVoid &&
                    canCorrectMoney && (
                        <Button
                            variant="ghost"
                            disabled={unsaved}
                            focusableWhenDisabled
                            onClick={() => setVoiding(true)}
                        >
                            <Ban data-icon="inline-start" />
                            Void card
                        </Button>
                    )
                )
            }
            footer={footer}
        />
    );
}

/**
 * Check a guest's registration card, then print it or hand it to the guest. Nobody signs here. Choices and text save by
 * themselves. See docs/16-registration/04-signing-flow.md#staff-card-sheet.
 */
export function RegistrationCardSheet(props: Props) {
    return <CardSheet key={useFreshOnOpen(props.open)} {...props} />;
}
