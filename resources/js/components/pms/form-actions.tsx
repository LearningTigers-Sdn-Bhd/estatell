import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * The footer of a full-page form: Cancel and the primary button, right aligned. By default it sticks to the bottom of
 * the window while the form scrolls. With `fixed` it is a plain footer row for a page that uses the `fixed` layout
 * variant, below the scroll region, so it is always visible. With `stacked` the buttons are full width on a phone, the
 * primary one on top, like a Dialog footer.
 */
export function FormActions({
    children,
    fixed = false,
    stacked = false,
}: {
    children: ReactNode;
    fixed?: boolean;
    stacked?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex gap-2 border-t px-4 py-3',
                stacked
                    ? 'flex-col-reverse sm:flex-row sm:flex-wrap sm:items-center sm:justify-end'
                    : 'flex-wrap items-center justify-end',
                fixed
                    ? 'shrink-0 bg-muted/50'
                    : 'sticky bottom-0 z-10 -mx-4 bg-muted',
            )}
        >
            {children}
        </div>
    );
}
