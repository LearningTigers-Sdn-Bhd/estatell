import { Check, Copy, TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';

type Notice = App.Data.Reservations.OtaCancelNoticeData;

function CopyLine({ label, value }: { label: string; value: string }) {
    const [copied, copy] = useClipboard();

    return (
        <span className="flex flex-wrap items-center gap-2">
            {label} {value}
            <Button
                type="button"
                variant="outline"
                size="xs"
                aria-label={`Copy ${label}`}
                onClick={() => copy(value)}
            >
                {copied === null ? (
                    <Copy data-icon="inline-start" />
                ) : (
                    <Check data-icon="inline-start" />
                )}
                {copied === null ? 'Copy' : 'Copied'}
            </Button>
        </span>
    );
}

/**
 * Tells staff to cancel on the OTA, because Estatell cannot cancel a booking there. `wholeBooking` is false when other
 * rooms of the booking stay. With `onStillHere` it is the note alone, ending with the link that opens the cancel form
 * for a booking the OTA already cancelled and Estatell did not hear about. Without it, it is the warning above that form.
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
    const { otaName, bookingNumber, propertyId, isLinked } = notice;
    const cancelled = wholeBooking ? 'cancelled' : 'removed';
    const note = {
        title: `${wholeBooking ? 'Cancel this booking' : 'Remove this'} on ${otaName}${isLinked ? '' : ' first'}`,
        text: !isLinked
            ? `Then cancel it here too. Estatell won't get the cancellation from ${otaName}.`
            : wholeBooking
              ? `When ${otaName} cancels it, Estatell will automatically receive the cancellation and update it here.`
              : `When ${otaName} removes it, Estatell will automatically receive the change and update it here.`,
    };
    const warning = {
        title: `Only if ${otaName} already ${cancelled} it`,
        text:
            wholeBooking || !isLinked
                ? `If not, the guest keeps the ${otaName} booking and the room can be sold again.`
                : `If not, the next change from ${otaName} can add it back.`,
    };

    return (
        <Alert>
            <TriangleAlert aria-hidden className="text-warning-text!" />
            <AlertTitle>{onStillHere ? note.title : warning.title}</AlertTitle>
            <AlertDescription className="flex flex-col gap-2">
                <span>{onStillHere ? note.text : warning.text}</span>
                {(bookingNumber !== null || propertyId !== null) && (
                    <div className="flex flex-col gap-1 text-foreground">
                        {bookingNumber !== null && (
                            <CopyLine
                                label={`${otaName} booking no.`}
                                value={bookingNumber}
                            />
                        )}
                        {propertyId !== null && (
                            <CopyLine
                                label={`${otaName} property ID`}
                                value={propertyId}
                            />
                        )}
                    </div>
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
