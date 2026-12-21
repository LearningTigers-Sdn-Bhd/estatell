import { router } from '@inertiajs/react';
import { ImagePlus } from 'lucide-react';
import { useState } from 'react';
import type { Area } from 'react-easy-crop';
import { ImageCropArea } from '@/components/pms/image-crop-area';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { FieldError } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { cropImageFile } from '@/lib/crop-image';
import type { CropImageType } from '@/lib/crop-image';

/** An image to crop: an object URL and its file type. */
export type ImageSource = { url: string; type: CropImageType };

/** Where the cropped file goes and how it is shaped. */
export type ImageCropTarget = {
    /** The dialog title, for example "Crop logo". */
    title: string;
    /** Width divided by height: 1 for a square logo, 16 / 9 for a cover. */
    aspect: number;
    /** The widest saved file, in pixels. */
    maxWidth: number;
    /** The POST URL of the upload. */
    uploadUrl: string;
    /** The form field of the file, which is also the key of its validation error. */
    field: string;
    /** The file name without extension, for example "logo". */
    fileName: string;
    /** Rounds the crop frame to match where the image is shown. */
    cropAreaClassName?: string;
    /** Keeps the page's state after the upload, for a page with an unsaved form (the blog editor). */
    preserveState?: boolean;
};

/**
 * Crops an image to the target's shape and uploads it. The image always fills the frame: it cannot zoom out or move
 * past its edges. Used for the property logo (square) and the blog cover (16:9).
 */
export function ImageCropDialog({
    target,
    source,
    open,
    onOpenChange,
    onChooseAnother,
}: {
    target: ImageCropTarget;
    source: ImageSource | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onChooseAnother?: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={target.aspect > 1 ? 'sm:max-w-xl' : 'sm:max-w-md'}
            >
                <DialogHeader>
                    <DialogTitle>{target.title}</DialogTitle>
                    <DialogDescription>
                        Drag to move. Zoom to fit.
                    </DialogDescription>
                </DialogHeader>
                {source && (
                    <ImageCropper
                        key={source.url}
                        target={target}
                        source={source}
                        onChooseAnother={onChooseAnother}
                        onCancel={() => onOpenChange(false)}
                        onSaved={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function ImageCropper({
    target,
    source,
    onChooseAnother,
    onCancel,
    onSaved,
}: {
    target: ImageCropTarget;
    source: ImageSource;
    onChooseAnother?: () => void;
    onCancel: () => void;
    onSaved: () => void;
}) {
    const [area, setArea] = useState<Area>();
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string>();

    const save = async () => {
        if (!area) {
            return;
        }

        setError(undefined);
        setSaving(true);

        try {
            const file = await cropImageFile(
                source,
                area,
                target.fileName,
                target.maxWidth,
            );

            router.post(
                target.uploadUrl,
                { [target.field]: file },
                {
                    forceFormData: true,
                    preserveScroll: true,
                    preserveState: target.preserveState ?? false,
                    onSuccess: onSaved,
                    onError: (errors) => setError(errors[target.field]),
                    onFinish: () => setSaving(false),
                },
            );
        } catch (exception) {
            setError(
                exception instanceof Error
                    ? exception.message
                    : 'The image could not be cropped.',
            );
            setSaving(false);
        }
    };

    return (
        <>
            <ImageCropArea
                url={source.url}
                aspect={target.aspect}
                cropAreaClassName={target.cropAreaClassName}
                onAreaChange={setArea}
            />
            <FieldError>{error}</FieldError>
            <DialogFooter>
                {onChooseAnother && (
                    <Button
                        type="button"
                        variant="outline"
                        className="sm:mr-auto"
                        onClick={onChooseAnother}
                    >
                        <ImagePlus data-icon="inline-start" />
                        Choose another image
                    </Button>
                )}
                <Button type="button" variant="outline" onClick={onCancel}>
                    Cancel
                </Button>
                <Button
                    type="button"
                    disabled={saving || !area}
                    focusableWhenDisabled
                    onClick={save}
                >
                    {saving && <Spinner data-icon="inline-start" />}
                    Save
                </Button>
            </DialogFooter>
        </>
    );
}
