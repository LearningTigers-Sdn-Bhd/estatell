import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { cn } from '@/lib/utils';

type Props = {
    search: string;
    onSearchChange: (search: string) => void;
    searchPlaceholder?: string;
    /** Shown before the search box, for example a Cards or List switch. On a phone it sits above the box, unless `childrenRow` is set. */
    leading?: ReactNode;
    /** Filters such as `EnumSelect`s, shown after the search box. */
    children?: ReactNode;
    /**
     * Keeps `children` on a row of their own, sharing its width, until they fit beside the search box, and `leading`
     * beside the box on a phone too. For a bar with many buttons. Needs an `@container` around the bar.
     */
    childrenRow?: boolean;
};

/**
 * Search box plus filters for Index pages. The search is debounced so typing makes one request. Text typed while a
 * request is in flight is kept; the box follows the `search` prop only when something else changes it (a cleared filter).
 * The box keeps a minimum width, so on a tablet the filters wrap to a new line instead of squeezing it.
 */
export function FilterBar({
    search,
    onSearchChange,
    searchPlaceholder = 'Search',
    leading,
    children,
    childrenRow = false,
}: Props) {
    const [draft, setDraft] = useState(search);
    const latest = useRef(onSearchChange);
    /** The last value the box sent up, so the page echoing it back is not mistaken for an outside change. */
    const sent = useRef(search);

    useEffect(() => {
        latest.current = onSearchChange;
    }, [onSearchChange]);

    useEffect(() => {
        if (search !== sent.current) {
            sent.current = search;
            setDraft(search);
        }
    }, [search]);

    useEffect(() => {
        if (draft === sent.current) {
            return;
        }

        const timeout = setTimeout(() => {
            sent.current = draft;
            latest.current(draft);
        }, 300);

        return () => clearTimeout(timeout);
    }, [draft]);

    return (
        <div className="flex flex-wrap items-center gap-2">
            {leading}
            <InputGroup
                className={cn(
                    'sm:w-auto sm:min-w-56 sm:flex-1',
                    childrenRow ? 'w-auto flex-1' : 'w-full',
                )}
            >
                <InputGroupAddon>
                    <Search />
                </InputGroupAddon>
                <InputGroupInput
                    type="search"
                    value={draft}
                    onChange={(event) => setDraft(event.target.value)}
                    placeholder={searchPlaceholder}
                    aria-label={searchPlaceholder}
                />
            </InputGroup>
            {childrenRow ? (
                <div className="flex w-full flex-wrap items-center gap-2 *:grow @6xl:w-auto @6xl:*:grow-0">
                    {children}
                </div>
            ) : (
                children
            )}
        </div>
    );
}
