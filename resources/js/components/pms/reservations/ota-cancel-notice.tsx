import { Check, Copy, TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldContent,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { useClipboard } from '@/hooks/use-clipboard';

type Notice = App.Data.Reservations.OtaCancelNoticeData;

/**
 * Tells staff to cancel on the OTA first, because Estatell cannot cancel a booking there. `wholeBooking` is false when
 * other rooms of the booking stay.
 */
export function OtaCancelNotice({
    notice,
    wholeBooking,
}: {
    notice: Notice;
    wholeBooking: boolean;
}) {
    const [copied, copy] = useClipboard();
    const { otaName, bookingNumber, isLinked } = notice;

    return (
        <Alert>
            <TriangleAlert aria-hidden className="text-warning-text!" />
            <AlertTitle>
                {wholeBooking
                    ? `Cancel this booking on ${otaName} first`
                    : `Remove this on ${otaName} first`}
            </AlertTitle>
            <AlertDescription className="flex flex-col gap-2">
                <span>
                    {!isLinked
                        ? `Then cancel it here too. Estatell won't get the cancellation from ${otaName}.`
                        : wholeBooking
                          ? `If you cancel only here, the guest still has the booking on ${otaName} and the room can be sold again. When ${otaName} cancels, Estatell cancels it by itself.`
                          : `If you cancel only here, the next change from ${otaName} can add it back.`}
                </span>
                {bookingNumber !== null && (
                    <span className="flex flex-wrap items-center gap-2 text-foreground">
                        {otaName} booking no. {bookingNumber}
                        <Button
                            type="button"
                            variant="outline"
                            size="xs"
                            onClick={() => copy(bookingNumber)}
                        >
                            {copied === null ? (
                                <Copy data-icon="inline-start" />
                            ) : (
                                <Check data-icon="inline-start" />
                            )}
                            {copied === null ? 'Copy' : 'Copied'}
                        </Button>
                    </span>
                )}
            </AlertDescription>
        </Alert>
    );
}

/** The tick that unlocks the rest of the cancel form. The server checks it again. */
export function OtaCancelledField({
    id,
    notice,
    wholeBooking,
    checked,
    onCheckedChange,
    error,
}: {
    id: string;
    notice: Notice;
    wholeBooking: boolean;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    error?: string;
}) {
    return (
        <div className="flex flex-col gap-2">
            <FieldLabel htmlFor={id}>
                <Field orientation="horizontal" data-invalid={!!error}>
                    <Checkbox
                        id={id}
                        checked={checked}
                        onCheckedChange={onCheckedChange}
                        aria-invalid={!!error}
                    />
                    <FieldContent>
                        <span className="text-sm font-medium">
                            Already {wholeBooking ? 'cancelled' : 'removed'} on{' '}
                            {notice.otaName}
                        </span>
                    </FieldContent>
                </Field>
            </FieldLabel>
            <FieldError>{error}</FieldError>
        </div>
    );
}
