import { Form } from '@inertiajs/react';
import { ImageIcon } from 'lucide-react';
import { useState } from 'react';
import { PanelHeading } from '@/components/pms/panel-heading';
import { ImageCropDialog } from '@/components/pms/image-crop-dialog';
import type { ImageCropTarget } from '@/components/pms/image-crop-dialog';
import { LogoTile } from '@/components/pms/logo-tile';
import { useLogoPicker } from '@/components/pms/use-logo-picker';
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
import { LOGO_MAX_SIZE } from '@/lib/crop-image';
import { destroy, store } from '@/routes/settings/logo';

const CROP_TARGET: ImageCropTarget = {
    title: 'Crop logo',
    aspect: 1,
    maxWidth: LOGO_MAX_SIZE,
    uploadUrl: store.url(),
    field: 'logo',
    fileName: 'logo',
    cropAreaClassName: 'rounded-2xl',
};

/**
 * The property logo in a rounded tile. A picked image opens the crop dialog, which uploads a square file. The logo
 * is not part of the profile Save.
 */
export function PropertyLogoField({
    logoUrl,
    name,
    subtitle,
}: {
    logoUrl: string | null;
    /** The property name under the tile. */
    name: string;
    /** A short line under the name, for example "Resort · Kota Kinabalu, Malaysia". */
    subtitle?: string;
}) {
    const [cropOpen, setCropOpen] = useState(false);
    const [viewOpen, setViewOpen] = useState(false);
    const [removeOpen, setRemoveOpen] = useState(false);
    const picker = useLogoPicker({
        currentUrl: logoUrl,
        onSource: () => setCropOpen(true),
    });

    return (
        <section className="flex flex-col gap-4">
            <PanelHeading
                icon={ImageIcon}
                title="Logo"
                description="Shown in the app, to guests and on printed documents. It is saved as soon as you crop it."
            />
            <Field className="gap-3">
                <input {...picker.inputProps} />
                <div className="flex flex-col items-center gap-4 rounded-xl border bg-card bg-gradient-to-br from-primary/20 via-primary/5 to-card px-4 pt-8 pb-6 text-center">
                    <LogoTile
                        url={logoUrl}
                        alt="Property logo"
                        loading={picker.loadingCurrent}
                        onPick={picker.pickFile}
                        onView={() => setViewOpen(true)}
                        onEdit={picker.editCurrent}
                        onDelete={() => setRemoveOpen(true)}
                    />
                    <div className="flex min-w-0 flex-col gap-0.5">
                        <p className="truncate text-base font-medium">{name}</p>
                        {subtitle && (
                            <p className="truncate text-sm text-muted-foreground">
                                {subtitle}
                            </p>
                        )}
                    </div>
                </div>
                <FieldDescription>
                    PNG or JPEG, up to 10 MB. You crop it to a square.
                </FieldDescription>
                <FieldError>{picker.error}</FieldError>
            </Field>

            <ImageCropDialog
                target={CROP_TARGET}
                source={picker.source}
                open={cropOpen}
                onOpenChange={setCropOpen}
                onChooseAnother={logoUrl ? picker.pickFile : undefined}
            />

            {logoUrl && (
                <Dialog open={viewOpen} onOpenChange={setViewOpen}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Property logo</DialogTitle>
                        </DialogHeader>
                        <div className="flex aspect-square items-center justify-center overflow-hidden rounded-2xl border bg-muted">
                            <img
                                src={logoUrl}
                                alt="Property logo"
                                className="size-full object-contain"
                            />
                        </div>
                        <DialogFooter showCloseButton />
                    </DialogContent>
                </Dialog>
            )}

            <AlertDialog open={removeOpen} onOpenChange={setRemoveOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove the logo?</AlertDialogTitle>
                        <AlertDialogDescription>
                            PDFs will start the header with the property name.
                            You can upload a logo again later.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <Form
                        {...destroy.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setRemoveOpen(false)}
                    >
                        {({ processing }) => (
                            <AlertDialogFooter>
                                <AlertDialogCancel>Cancel</AlertDialogCancel>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                    focusableWhenDisabled
                                >
                                    {processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Remove logo
                                </Button>
                            </AlertDialogFooter>
                        )}
                    </Form>
                </AlertDialogContent>
            </AlertDialog>
        </section>
    );
}
