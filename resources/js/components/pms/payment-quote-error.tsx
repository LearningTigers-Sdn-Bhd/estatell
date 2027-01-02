import { FormError } from '@/components/pms/form-error';
import { Button } from '@/components/ui/button';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { AlertCircleIcon } from 'lucide-react';

/** The message sits at the end of a long form, under the fold on a small screen. */
function showInView(element: HTMLDivElement | null) {
    element?.scrollIntoView({ block: 'nearest' });
}

/**
 * Why a payment or refund has no total yet, so its form cannot be sent: the server's refusal, or no answer at all, with
 * **Try again**. Shows nothing while the quote is fine or on its way.
 */
export function PaymentQuoteError({
    error,
    failed,
    onRetry,
}: {
    error?: string | null;
    failed: boolean;
    onRetry: () => void;
}) {
    if (error) {
        return <FormError errors={{ form: error }} />;
    }

    if (!failed) {
        return null;
    }

    return (
        <Alert ref={showInView} variant="destructive">
            <AlertCircleIcon />
            <AlertDescription className="flex flex-col items-start gap-2">
                The total could not be worked out. Try again, or reload the page
                if it keeps failing.
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onRetry}
                >
                    Try again
                </Button>
            </AlertDescription>
        </Alert>
    );
}
