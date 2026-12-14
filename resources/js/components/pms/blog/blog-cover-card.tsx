import { router } from '@inertiajs/react';
import { ImageIcon, ImageOff, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { PanelHeading } from '@/components/pms/panel-heading';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { destroy, store } from '@/routes/admin/blog/cover';

/**
 * The cover image of a post: on the blog list, at the top of the post and as the share image. It saves as soon as a
 * file is picked, like the concierge lobby photo.
 */
export function BlogCoverCard({
    postId,
    coverUrl,
    maxKb,
}: {
    postId: number;
    coverUrl: string | null;
    maxKb: number;
}) {
    const fileInput = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();

    const upload = (file: File) => {
        setError(undefined);
        router.post(
            store.url(postId),
            { image: file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onError: (errors) => setError(errors.image),
                onFinish: () => {
                    setBusy(false);

                    if (fileInput.current) {
                        fileInput.current.value = '';
                    }
                },
            },
        );
    };

    return (
        <section className="flex flex-col gap-3">
            <PanelHeading
                icon={ImageIcon}
                title="Cover image"
                description="Shown on the blog list, above the post and when the post is shared."
            />
            <div className="flex flex-col gap-3 px-2">
                <div className="flex aspect-video items-center justify-center overflow-hidden rounded-md border bg-muted">
                    {coverUrl ? (
                        <img
                            src={coverUrl}
                            alt="Cover image preview"
                            className="size-full object-cover"
                        />
                    ) : (
                        <ImageIcon
                            className="size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                    )}
                </div>
                <input
                    ref={fileInput}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    onChange={(event) => {
                        const file = event.target.files?.[0];

                        if (file) {
                            upload(file);
                        }
                    }}
                />
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        focusableWhenDisabled
                        onClick={() => fileInput.current?.click()}
                    >
                        {busy ? (
                            <Spinner data-icon="inline-start" />
                        ) : (
                            <Upload data-icon="inline-start" />
                        )}
                        {coverUrl ? 'Replace image' : 'Upload image'}
                    </Button>
                    {coverUrl && (
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={busy}
                            focusableWhenDisabled
                            onClick={() =>
                                router.delete(destroy.url(postId), {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                })
                            }
                        >
                            <ImageOff data-icon="inline-start" />
                            Remove
                        </Button>
                    )}
                </div>
                <p className="text-xs text-muted-foreground">
                    JPEG, PNG or WebP, up to {maxKb / 1024} MB. Landscape, 1600
                    × 900 or larger, works best.
                </p>
                <FieldError>{error}</FieldError>
            </div>
        </section>
    );
}
