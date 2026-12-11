import { Form, usePage } from '@inertiajs/react';
import { MailX } from 'lucide-react';
import {
    Alert,
    AlertAction,
    AlertDescription,
    AlertTitle,
} from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { destroy } from '@/routes/admin/mail-teams/pause';

/** An ISO timestamp as "10 Dec 2026, 14:05" in the admin's own time zone. */
function formatPausedAt(pausedAt: string): string {
    return new Date(pausedAt).toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/**
 * Shown to admins while MillionSend has paused one of Estatell's mail teams. MillionSend sends no event when it
 * reinstates a team, so an admin clears the banner by hand. See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
 */
export function AdminMailPauseBanner() {
    const { mailPauses } = usePage().props;

    if (!mailPauses || mailPauses.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2 px-4 pt-4">
            {mailPauses.map((pause) => (
                <Alert key={pause.team} variant="destructive" role="alert">
                    <MailX aria-hidden />
                    <AlertTitle>
                        {pause.label} is paused by MillionSend since{' '}
                        <time
                            dateTime={pause.pausedAt}
                            className="tabular-nums"
                        >
                            {formatPausedAt(pause.pausedAt)}
                        </time>
                    </AlertTitle>
                    <AlertDescription>{pause.effect}</AlertDescription>
                    <AlertAction>
                        <Form
                            {...destroy.form(pause.team)}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                    focusableWhenDisabled
                                >
                                    {processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Clear
                                    <span className="sr-only">
                                        {' '}
                                        {pause.label} pause
                                    </span>
                                </Button>
                            )}
                        </Form>
                    </AlertAction>
                </Alert>
            ))}
        </div>
    );
}
