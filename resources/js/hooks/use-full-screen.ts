import { setLayoutProps } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { AppLayoutProps } from '@/types';

/**
 * Whether the page is shown without the staff shell's navbar, breadcrumbs and rail. It lasts until the user leaves the
 * page: the next page starts with the shell, also after a link that keeps the state.
 */
export function useFullScreen(): [boolean, (fullScreen: boolean) => void] {
    const [fullScreen, setFullScreen] = useState(false);

    useEffect(() => {
        const set = (value: boolean) =>
            setLayoutProps<Pick<AppLayoutProps, 'fullScreen'>>({
                fullScreen: value,
            });

        set(fullScreen);

        return () => set(false);
    }, [fullScreen]);

    return [fullScreen, setFullScreen];
}
