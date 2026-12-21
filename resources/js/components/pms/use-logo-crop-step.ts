import { useEffect, useState } from 'react';
import { useLogoPicker } from '@/components/pms/use-logo-picker';
import { cropImageFile } from '@/lib/crop-image';
import type { CropArea } from '@/lib/crop-image';

/**
 * A logo that is cropped as a step inside a form Dialog and saved with the form. The Dialog shows the crop while
 * `cropping` is true. `onChange` gets the cropped file, or null when the logo is deleted.
 */
export function useLogoCropStep({
    savedUrl,
    onChange,
}: {
    /** The saved logo file, or null. */
    savedUrl: string | null;
    onChange: (file: File | null) => void;
}) {
    /** The saved logo, a preview of a new one, or null when there is none or it was deleted here. */
    const [logoUrl, setLogoUrl] = useState(savedUrl);
    const [cropping, setCropping] = useState(false);
    const [area, setArea] = useState<CropArea>();
    const [cropError, setCropError] = useState<string>();
    const picker = useLogoPicker({
        currentUrl: logoUrl,
        onSource: () => {
            setArea(undefined);
            setCropError(undefined);
            setCropping(true);
        },
    });

    // A preview holds the file in memory until its URL is released.
    useEffect(() => {
        return () => {
            if (logoUrl?.startsWith('blob:')) {
                URL.revokeObjectURL(logoUrl);
            }
        };
    }, [logoUrl]);

    const applyCrop = async () => {
        if (!picker.source || !area) {
            return;
        }

        try {
            const file = await cropImageFile(picker.source, area, 'logo');

            onChange(file);
            setLogoUrl(URL.createObjectURL(file));
            setCropping(false);
        } catch (exception) {
            setCropError(
                exception instanceof Error
                    ? exception.message
                    : 'The image could not be cropped.',
            );
        }
    };

    return {
        picker,
        logoUrl,
        cropping,
        canApply: area !== undefined,
        cropError,
        setArea,
        applyCrop,
        cancelCrop: () => setCropping(false),
        remove: () => {
            onChange(null);
            setLogoUrl(null);
        },
    };
}
