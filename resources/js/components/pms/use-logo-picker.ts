import { useEffect, useRef, useState } from 'react';
import type { ImageSource } from '@/components/pms/image-crop-dialog';

/** The largest file the browser accepts before cropping. Only the small cropped file is uploaded. */
const MAX_PICK_BYTES = 10 * 1024 * 1024;

export const LOGO_TYPES = ['image/png', 'image/jpeg'] as const;

function isLogoType(type: string): type is ImageSource['type'] {
    return (LOGO_TYPES as readonly string[]).includes(type);
}

/**
 * Picks a logo file, or loads the current logo again, and checks its type and size before cropping. `onSource` opens the
 * crop. Spread `inputProps` on one hidden file input. Shared by the property logo and the booking source logo.
 */
export function useLogoPicker({
    currentUrl,
    onSource,
}: {
    /** The current logo file, for Edit. */
    currentUrl: string | null;
    onSource: () => void;
}) {
    const fileInput = useRef<HTMLInputElement>(null);
    const [source, setSource] = useState<ImageSource | null>(null);
    const [loadingCurrent, setLoadingCurrent] = useState(false);
    const [error, setError] = useState<string>();

    useEffect(() => {
        return () => {
            if (source) {
                URL.revokeObjectURL(source.url);
            }
        };
    }, [source]);

    const open = (blob: Blob) => {
        if (!isLogoType(blob.type)) {
            setError('The logo must be a PNG or JPEG image.');

            return;
        }

        if (blob.size > MAX_PICK_BYTES) {
            setError('Choose an image up to 10 MB.');

            return;
        }

        setError(undefined);
        setSource({ url: URL.createObjectURL(blob), type: blob.type });
        onSource();
    };

    const editCurrent = async () => {
        if (!currentUrl) {
            return;
        }

        setLoadingCurrent(true);

        try {
            const response = await fetch(currentUrl);

            if (!response.ok) {
                throw new Error();
            }

            open(await response.blob());
        } catch {
            setError('The current logo could not be loaded.');
        } finally {
            setLoadingCurrent(false);
        }
    };

    return {
        source,
        error,
        loadingCurrent,
        editCurrent,
        pickFile: () => fileInput.current?.click(),
        inputProps: {
            ref: fileInput,
            type: 'file',
            accept: LOGO_TYPES.join(','),
            className: 'hidden',
            'aria-label': 'Logo file',
            onChange: (event: React.ChangeEvent<HTMLInputElement>) => {
                const file = event.target.files?.[0];
                event.target.value = '';

                if (file) {
                    open(file);
                }
            },
        } as const,
    };
}
