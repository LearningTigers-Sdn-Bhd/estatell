import { router } from '@inertiajs/react';
import { Eye, ImageIcon, Pencil, Trash2, Upload } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ImageCropDialog } from '@/components/pms/image-crop-dialog';
import type {
    ImageCropTarget,
    ImageSource,
} from '@/components/pms/image-crop-dialog';
import { ImageTileAction } from '@/components/pms/image-tile-action';
import { PanelHeading } from '@/components/pms/panel-heading';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldDescription, FieldError } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { destroy, store } from '@/routes/admin/blog/cover';

/** The largest file the browser accepts before cropping. Only the cropped file is uploaded. */
const MAX_PICK_BYTES = 10 * 1024 * 1024;

/** The width of a saved cover, in pixels: the width of the public `web` conversion. */
const COVER_WIDTH = 1600;

const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'] as const;

function isAcceptedType(type: string): type is ImageSource['type'] {
    return (ACCEPTED_TYPES as readonly string[]).includes(type);
}

/**
 * The cover image of a post: on the blog list, at the top of the post and as the share image. It works like the
 * property logo: a picked image opens the crop dialog, which uploads a 16:9 file at once, and the tile shows View,
 * Edit and Delete on hover. The cover is not part of the post's Save.
 */
export function BlogCoverCard({
    postId,
    coverUrl,
    coverOriginalUrl,
}: {
    postId: number;
    /** The small preview. */
    coverUrl: string | null;
    /** The saved file, for View and Edit. */
    coverOriginalUrl: string | null;
}) {
    const fileInput = useRef<HTMLInputElement>(null);
    const [source, setSource] = useState<ImageSource | null>(null);
    const [cropOpen, setCropOpen] = useState(false);
    const [viewOpen, setViewOpen] = useState(false);
    const [removeOpen, setRemoveOpen] = useState(false);
    const [removing, setRemoving] = useState(false);
    const [loadingCurrent, setLoadingCurrent] = useState(false);
    const [error, setError] = useState<string>();

    const cropTarget: ImageCropTarget = {
        title: 'Crop cover image',
        aspect: 16 / 9,
        maxWidth: COVER_WIDTH,
        uploadUrl: store.url(postId),
        field: 'image',
        fileName: 'cover',
        cropAreaClassName: 'rounded-md',
        preserveState: true,
    };

    useEffect(() => {
        return () => {
            if (source) {
                URL.revokeObjectURL(source.url);
            }
        };
    }, [source]);

    const openCrop = (blob: Blob) => {
        if (!isAcceptedType(blob.type)) {
            setError('The cover must be a JPEG, PNG or WebP image.');

            return;
        }

        if (blob.size > MAX_PICK_BYTES) {
            setError('Choose an image up to 10 MB.');

            return;
        }

        setError(undefined);
        setSource({ url: URL.createObjectURL(blob), type: blob.type });
        setCropOpen(true);
    };

    const pickFile = () => fileInput.current?.click();

    const editCurrent = async () => {
        if (!coverOriginalUrl) {
            return;
        }

        setLoadingCurrent(true);

        try {
            const response = await fetch(coverOriginalUrl);

            if (!response.ok) {
                throw new Error();
            }

            openCrop(await response.blob());
        } catch {
            setError('The current cover could not be loaded.');
        } finally {
            setLoadingCurrent(false);
        }
    };

    const remove = () =>
        router.delete(destroy.url(postId), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setRemoving(true),
            onSuccess: () => setRemoveOpen(false),
            onFinish: () => setRemoving(false),
        });

    return (
        <section className="flex flex-col gap-4">
            <PanelHeading
                icon={ImageIcon}
                title="Cover image"
                description="Shown on the blog list, above the post and when the post is shared. It is saved as soon as you crop it."
            />
            <Field className="gap-3">
                <input
                    ref={fileInput}
                    type="file"
                    accept={ACCEPTED_TYPES.join(',')}
                    className="hidden"
                    aria-label="Cover image file"
                    onChange={(event) => {
                        const file = event.target.files?.[0];
                        event.target.value = '';

                        if (file) {
                            openCrop(file);
                        }
                    }}
                />
                {coverUrl ? (
                    <div className="group relative flex aspect-video w-full max-w-sm items-center justify-center overflow-hidden rounded-xl border bg-muted">
                        <img
                            src={coverUrl}
                            alt="Cover image"
                            className="size-full object-cover"
                        />
                        <div className="absolute inset-0 flex items-center justify-center gap-1 bg-foreground/60 opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 pointer-coarse:opacity-100">
                            <ImageTileAction
                                icon={Eye}
                                label="View cover image"
                                onClick={() => setViewOpen(true)}
                            />
                            <ImageTileAction
                                icon={Pencil}
                                label="Edit cover image"
                                loading={loadingCurrent}
                                onClick={editCurrent}
                            />
                            <ImageTileAction
                                icon={Trash2}
                                label="Delete cover image"
                                onClick={() => setRemoveOpen(true)}
                            />
                        </div>
                    </div>
                ) : (
                    <button
                        type="button"
                        className="flex aspect-video w-full max-w-sm flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-muted-foreground/40 bg-card text-muted-foreground transition-colors outline-none hover:border-muted-foreground/70 hover:bg-muted hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/50"
                        onClick={pickFile}
                    >
                        <Upload className="size-5" />
                        <span className="text-sm">Upload image</span>
                    </button>
                )}
                <FieldDescription>
                    JPEG, PNG or WebP, up to 10 MB. You crop it to 16:9.
                </FieldDescription>
                <FieldError>{error}</FieldError>
            </Field>

            <ImageCropDialog
                target={cropTarget}
                source={source}
                open={cropOpen}
                onOpenChange={setCropOpen}
                onChooseAnother={coverUrl ? pickFile : undefined}
            />

            {coverOriginalUrl && (
                <Dialog open={viewOpen} onOpenChange={setViewOpen}>
                    <DialogContent className="sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle>Cover image</DialogTitle>
                        </DialogHeader>
                        <div className="flex aspect-video items-center justify-center overflow-hidden rounded-xl border bg-muted">
                            <img
                                src={coverOriginalUrl}
                                alt="Cover image"
                                className="size-full object-cover"
                            />
                        </div>
                        <DialogFooter showCloseButton />
                    </DialogContent>
                </Dialog>
            )}

            <AlertDialog open={removeOpen} onOpenChange={setRemoveOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Remove the cover image?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            The post shows without a cover on the blog list and
                            when shared. You can upload one again later.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={removing}
                            focusableWhenDisabled
                            onClick={remove}
                        >
                            {removing && <Spinner data-icon="inline-start" />}
                            Remove cover
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </section>
    );
}
