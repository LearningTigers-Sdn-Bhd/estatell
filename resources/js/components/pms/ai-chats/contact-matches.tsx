import { Form } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { link } from '@/routes/ai-chats/contacts';

/** Guests with the same phone as the contact, each with Link. Only a suggestion. */
export function ContactMatches({
    contactId,
    matches,
}: {
    contactId: number;
    matches: App.Data.AiAssistant.AiContactMatchData[];
}) {
    if (matches.length === 0) {
        return null;
    }

    return (
        <Alert>
            <TriangleAlert />
            <AlertTitle>
                {matches.length === 1
                    ? '1 guest has this phone'
                    : `${matches.length} guests have this phone`}
            </AlertTitle>
            <AlertDescription>
                <ul className="flex w-full flex-col gap-2 pt-1">
                    {matches.map(({ guest, stays }) => (
                        <li
                            key={guest.id}
                            className="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span className="min-w-0 truncate">
                                {guest.fullName} ({stays}{' '}
                                {stays === 1 ? 'stay' : 'stays'})
                            </span>
                            <Form
                                {...link.form({ contact: contactId })}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="guest_id"
                                            value={guest.id}
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="outline"
                                            aria-label={`Link to ${guest.fullName}`}
                                            disabled={processing}
                                            focusableWhenDisabled
                                        >
                                            {processing && (
                                                <Spinner data-icon="inline-start" />
                                            )}
                                            Link
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
