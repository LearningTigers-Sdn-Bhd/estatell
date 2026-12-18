import { router } from '@inertiajs/react';
import { ChevronDown, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** Refresh, as on the channel manager's own toolbars: reloads the page's data in place. */
export function RefreshButton({ only }: { only?: string[] }) {
    const [loading, setLoading] = useState(false);

    return (
        <Button
            variant="outline"
            disabled={loading}
            focusableWhenDisabled
            onClick={() =>
                router.reload({
                    only,
                    onStart: () => setLoading(true),
                    onFinish: () => setLoading(false),
                })
            }
        >
            {loading ? (
                <Spinner data-icon="inline-start" />
            ) : (
                <RefreshCw data-icon="inline-start" />
            )}
            Refresh
        </Button>
    );
}

/** The "Actions ⌄" link at the end of a table row, which opens the row's menu. Pass it to a menu trigger's `render`. */
export function ActionsLink({ label, ...props }: { label: string }) {
    return (
        <Button variant="link" size="sm" aria-label={label} {...props}>
            Actions
            <ChevronDown data-icon="inline-end" />
        </Button>
    );
}
