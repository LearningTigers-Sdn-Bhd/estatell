import { Button } from '@/components/ui/button';
import { FieldDescription } from '@/components/ui/field';
import { suggestEmail } from '@/lib/email-suggestion';

/**
 * A quiet "Did you mean ali@gmail.com?" line under a guest email field, with a "Use it" link that puts the
 * correction in the field. It never blocks saving. Shows nothing when the address looks fine.
 */
export function EmailSuggestionHint({
    email,
    onUse,
}: {
    email: string | null | undefined;
    onUse: (email: string) => void;
}) {
    const suggestion = suggestEmail(email ?? '');

    if (suggestion === null) {
        return null;
    }

    return (
        <FieldDescription aria-live="polite">
            Did you mean {suggestion}?{' '}
            <Button
                type="button"
                variant="link"
                size="xs"
                className="h-auto px-0"
                onClick={() => onUse(suggestion)}
            >
                Use it
            </Button>
        </FieldDescription>
    );
}
