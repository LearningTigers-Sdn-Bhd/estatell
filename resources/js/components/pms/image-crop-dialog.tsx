import { router } from '@inertiajs/react';
import { ImagePlus, ZoomIn, ZoomOut } from 'lucide-react';
import { useState } from 'react';
import Cropper from 'react-easy-crop';
import type { Area } from 'react-easy-crop';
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
import { Slider } from '@/components/ui/slider';
import { Spinner } from '@/components/ui/spinner';
import { cropImage } from '@/lib/crop-image';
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

const MIN_ZOOM = 1;
const MAX_ZOOM = 4;

const EXTENSIONS: Record<CropImageType, string> = {
    'image/png': 'png',
    'image/jpeg': 'jpg',
    'image/webp': 'webp',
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
    const [crop, setCrop] = useState({ x: 0, y: 0 });
    const [zoom, setZoom] = useState(1);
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
            const blob = await cropImage(
                source.url,
                area,
                source.type,
                target.maxWidth,
            );

            router.post(
                target.uploadUrl,
                {
                    [target.field]: new File(
                        [blob],
                        `${target.fileName}.${EXTENSIONS[source.type]}`,
                        { type: source.type },
                    ),
                },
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
            <div className="relative h-72 overflow-hidden rounded-lg bg-muted">
                <Cropper
                    image={source.url}
                    crop={crop}
                    zoom={zoom}
                    minZoom={MIN_ZOOM}
                    maxZoom={MAX_ZOOM}
                    aspect={target.aspect}
                    classes={{ cropAreaClassName: target.cropAreaClassName }}
                    cropperProps={{ 'aria-label': 'Crop area' }}
                    onCropChange={setCrop}
                    onZoomChange={setZoom}
                    onCropComplete={(_, pixels) => setArea(pixels)}
                />
            </div>
            <div className="flex items-center gap-3">
                <ZoomOut className="size-4 shrink-0 text-muted-foreground" />
                <Slider
                    aria-label="Zoom"
                    min={MIN_ZOOM}
                    max={MAX_ZOOM}
                    step={0.01}
                    value={[zoom]}
                    onValueChange={(value) =>
                        setZoom(Array.isArray(value) ? value[0] : value)
                    }
                />
                <ZoomIn className="size-4 shrink-0 text-muted-foreground" />
            </div>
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
