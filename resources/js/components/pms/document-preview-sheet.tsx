import { useState } from 'react';
import type { ReactNode } from 'react';
import { AutoSaveStatus } from '@/components/pms/auto-save-status';
import { FormError } from '@/components/pms/form-error';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { cn } from '@/lib/utils';

type View = 'edit' | 'preview';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    /** The document's status, beside the title. */
    badge?: ReactNode;
    description?: ReactNode;
    /** True while an auto-save is in flight. Undefined hides the status line, for a document with nothing to edit. */
    saving?: boolean;
    /** A refused save. `errors.form` shows above the fields. */
    errors?: Partial<Record<string, string>>;
    /** Shows skeletons while the optional prop with the document loads. */
    loading?: boolean;
    /** The fields. */
    form: ReactNode;
    /** The browser preview of the printed document. */
    preview: ReactNode;
    /** The actions at the end of the footer, the primary one last. */
    footer: ReactNode;
    /** A secondary action at the start of the footer, away from the others (for example Reset or Void). */
    footerStart?: ReactNode;
};

function LoadingFields() {
    return (
        <div className="flex flex-col gap-4" aria-busy="true">
            <Skeleton className="h-9 w-full" />
            <Skeleton className="h-9 w-full" />
            <Skeleton className="h-32 w-full" />
        </div>
    );
}

/**
 * A wide Sheet for editing a document before it prints: the fields on the left and a live preview on the right.
 * Below 1024 px the two columns become Edit and Preview tabs; under 768 px the Sheet is full screen. The page owns the
 * data, the saves and the footer buttons. See the preview sheet in the form containers part of the design system.
 */
export function DocumentPreviewSheet({
    open,
    onOpenChange,
    title,
    badge,
    description,
    saving,
    errors = {},
    loading = false,
    form,
    preview,
    footer,
    footerStart,
}: Props) {
    const [view, setView] = useState<View>('edit');

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="gap-0 data-[side=right]:w-full data-[side=right]:sm:max-w-none data-[side=right]:md:w-3/4">
                <SheetHeader className="border-b pr-12">
                    <div className="flex flex-wrap items-center gap-2">
                        <SheetTitle>{title}</SheetTitle>
                        {badge}
                    </div>
                    {description && (
                        <SheetDescription>{description}</SheetDescription>
                    )}
                    {saving !== undefined && <AutoSaveStatus saving={saving} />}
                </SheetHeader>

                <Tabs
                    value={view}
                    onValueChange={(next) => setView(next as View)}
                    className="border-b px-4 py-2 lg:hidden"
                >
                    <TabsList>
                        <TabsTrigger value="edit">Edit</TabsTrigger>
                        <TabsTrigger value="preview">Preview</TabsTrigger>
                    </TabsList>
                </Tabs>

                <div className="flex min-h-0 flex-1">
                    <div
                        className={cn(
                            'min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 lg:flex lg:w-90 lg:flex-none lg:border-r xl:w-110',
                            view === 'edit' ? 'flex' : 'hidden',
                        )}
                    >
                        <FormError errors={errors} />
                        {loading ? <LoadingFields /> : form}
                    </div>
                    <div
                        className={cn(
                            'min-h-0 flex-1 overflow-y-auto bg-muted/50 p-4 lg:block lg:p-6',
                            view === 'preview' ? 'block' : 'hidden',
                        )}
                    >
                        {loading ? (
                            <Skeleton className="mx-auto aspect-3/4 w-full max-w-2xl" />
                        ) : (
                            <div className="mx-auto w-full max-w-2xl">
                                {preview}
                            </div>
                        )}
                    </div>
                </div>

                <SheetFooter className="flex-row items-center justify-end border-t bg-muted/50">
                    {footerStart && (
                        <div className="mr-auto">{footerStart}</div>
                    )}
                    {footer}
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
