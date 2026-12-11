import { EmailSuggestionHint } from '@/components/pms/email-suggestion-hint';
import { useForm } from '@inertiajs/react';
import { Mail, MessageCircle } from 'lucide-react';
import { useState } from 'react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { formatMoney } from '@/components/pms/money-text';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { unlessRefused } from './pos-unless-refused';

function buildWhatsAppSummary(
    order: App.Data.Pos.PosOrderData,
    currency: App.Data.Property.CurrencyData | null,
): string {
    const receiptNo = order.orderNumber ?? `#${order.id}`;
    const lines = order.lines
        .filter((line) => line.kitchenStatus !== 'voided')
        .map((line) => {
            const name =
                line.variantName !== '' && line.variantName !== 'Regular'
                    ? `${line.itemName} (${line.variantName})`
                    : line.itemName;

            return `${Number(line.quantity)}x ${name} - ${formatMoney(line.lineTotal, currency)}`;
        });

    const parts = [
        `${order.outletName} · Receipt ${receiptNo}`,
        order.businessDate ? `Date: ${order.businessDate}` : '',
        '',
        ...lines,
        '',
        `Total: ${formatMoney(order.grandTotal, currency)}`,
    ].filter(
        (entry, idx, arr) => entry !== '' || (idx > 0 && arr[idx - 1] !== ''),
    );

    if (order.claimUrl) {
        parts.push('', `Claim e-Invoice: ${order.claimUrl}`);
    }

    return parts.join('\n');
}

function normalizeWhatsAppPhone(input: string): string {
    const digits = input.replace(/\D/g, '');

    if (digits.startsWith('0')) {
        return `60${digits.slice(1)}`;
    }

    return digits;
}

/**
 * Digital receipt sharing actions: Email receipt (via server mail notification) and WhatsApp receipt (deep link to wa.me).
 */
export function PosReceiptShare({
    order,
    currency,
    emailUrl,
    compact = false,
}: {
    order: App.Data.Pos.PosOrderData;
    currency: App.Data.Property.CurrencyData | null;
    emailUrl: string;
    compact?: boolean;
}) {
    const [emailOpen, setEmailOpen] = useState(false);
    const [whatsAppOpen, setWhatsAppOpen] = useState(false);
    const [phone, setPhone] = useState('+60');
    const [phoneError, setPhoneError] = useState<string | null>(null);
    const emailForm = useForm({ email: '' });

    if (order.status !== 'settled') {
        return null;
    }

    function sendWhatsApp() {
        const digits = normalizeWhatsAppPhone(phone);

        if (digits.length < 9) {
            setPhoneError('Enter a valid WhatsApp phone number.');

            return;
        }

        setPhoneError(null);
        const text = buildWhatsAppSummary(order, currency);
        window.open(
            `https://wa.me/${digits}?text=${encodeURIComponent(text)}`,
            '_blank',
            'noopener,noreferrer',
        );
        setWhatsAppOpen(false);
    }

    return (
        <>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className={compact ? 'min-h-11' : undefined}
                    onClick={() => setEmailOpen(true)}
                >
                    <Mail data-icon="inline-start" aria-hidden="true" />
                    Email receipt
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className={compact ? 'min-h-11' : undefined}
                    onClick={() => {
                        setPhoneError(null);
                        setWhatsAppOpen(true);
                    }}
                >
                    <MessageCircle
                        data-icon="inline-start"
                        aria-hidden="true"
                    />
                    WhatsApp
                </Button>
            </div>

            <FormOverlay
                variant="dialog"
                open={emailOpen}
                onOpenChange={setEmailOpen}
                title="Email digital receipt"
                description={`Send receipt ${order.orderNumber ?? `#${order.id}`} to the guest's email address.`}
                errors={emailForm.errors}
                processing={emailForm.processing}
                submitLabel="Send receipt"
                onSubmit={() =>
                    emailForm.post(emailUrl, {
                        preserveScroll: true,
                        onSuccess: unlessRefused(() => {
                            emailForm.reset();
                            setEmailOpen(false);
                        }),
                    })
                }
            >
                <Field data-invalid={!!emailForm.errors.email}>
                    <FieldLabel htmlFor={`receipt-email-${order.id}`}>
                        Guest email
                    </FieldLabel>
                    <Input
                        id={`receipt-email-${order.id}`}
                        type="email"
                        placeholder="guest@example.com"
                        value={emailForm.data.email}
                        onChange={(event) =>
                            emailForm.setData('email', event.target.value)
                        }
                    />
                    <FieldDescription>
                        Includes the itemized receipt
                        {order.claimUrl
                            ? ' and the LHDN e-Invoice self-claim link.'
                            : '.'}
                    </FieldDescription>
                    <EmailSuggestionHint
                        email={emailForm.data.email}
                        onUse={(email) => emailForm.setData('email', email)}
                    />
                    <FieldError>{emailForm.errors.email}</FieldError>
                </Field>
            </FormOverlay>

            <Dialog open={whatsAppOpen} onOpenChange={setWhatsAppOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Send receipt via WhatsApp</DialogTitle>
                        <DialogDescription>
                            Opens WhatsApp with a pre-filled receipt summary for{' '}
                            {order.orderNumber ?? `#${order.id}`}.
                        </DialogDescription>
                    </DialogHeader>
                    <Field data-invalid={phoneError !== null}>
                        <FieldLabel htmlFor={`receipt-whatsapp-${order.id}`}>
                            Guest phone number
                        </FieldLabel>
                        <Input
                            id={`receipt-whatsapp-${order.id}`}
                            type="tel"
                            placeholder="+60123456789"
                            value={phone}
                            onChange={(event) => {
                                setPhone(event.target.value);
                                setPhoneError(null);
                            }}
                        />
                        <FieldDescription>
                            Malaysian numbers starting with 0 automatically use
                            country code +60.
                        </FieldDescription>
                        <FieldError>{phoneError}</FieldError>
                    </Field>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setWhatsAppOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="button" onClick={sendWhatsApp}>
                            <MessageCircle
                                data-icon="inline-start"
                                aria-hidden="true"
                            />
                            Open WhatsApp
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
