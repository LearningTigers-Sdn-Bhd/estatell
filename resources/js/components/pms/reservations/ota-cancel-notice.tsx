import { Check, Copy, TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { useClipboard } from '@/hooks/use-clipboard';

type Notice = App.Data.Reservations.OtaCancelNoticeData;

/**
 * Tells staff to cancel on the OTA, because Estatell cannot cancel a booking there. `wholeBooking` is false when other
 * rooms of the booking stay. With `onStillHere` it ends with the link that opens the rest of the cancel form, for a
 * booking the OTA already cancelled and Estatell did not hear about.
 */
export function OtaCancelNotice({
    notice,
    wholeBooking,
    onStillHere,
}: {
    notice: Notice;
    wholeBooking: boolean;
    onStillHere?: () => void;
}) {
    const [copied, copy] = useClipboard();
    const { otaName, bookingNumber, isLinked } = notice;
    const cancelled = wholeBooking ? 'cancelled' : 'removed';

    return (
        <Alert>
            <TriangleAlert aria-hidden className="text-warning-text!" />
            <AlertTitle>
                {wholeBooking ? 'Cancel this booking' : 'Remove this'} on{' '}
                {otaName}
                {isLinked ? '' : ' first'}
            </AlertTitle>
            <AlertDescription className="flex flex-col gap-2">
                <span>
                    {!isLinked
                        ? `Then cancel it here too. Estatell won't get the cancellation from ${otaName}.`
                        : wholeBooking
                          ? `When ${otaName} cancels it, Estatell cancels it automatically.`
                          : `When ${otaName} removes it, Estatell cancels it here automatically.`}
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
                {onStillHere && (
                    <Button
                        type="button"
                        variant="link"
                        size="sm"
                        className="h-auto self-start p-0 text-left whitespace-normal"
                        onClick={onStillHere}
                    >
                        {isLinked
                            ? `Already ${cancelled} on ${otaName} but still here?`
                            : `Already ${cancelled} on ${otaName}? Cancel it here`}
                    </Button>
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
                        <FieldDescription>
                            {wholeBooking || !notice.isLinked
                                ? `If it is still active on ${notice.otaName}, the guest keeps that booking and the room can be sold again.`
                                : `If it is still on ${notice.otaName}, the next change from ${notice.otaName} can add it back.`}{' '}
                            This is logged with your name.
                        </FieldDescription>
                    </FieldContent>
                </Field>
            </FieldLabel>
            <FieldError>{error}</FieldError>
        </div>
    );
}
