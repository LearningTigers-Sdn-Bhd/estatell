import { Form, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    EyeOff,
    MoreVertical,
    Pencil,
    RotateCcw,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import type { EnumOption } from '@/components/pms/enum-select';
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
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { destroy, hide, move, reset, show } from '@/routes/reservations/views';
import type { SortOption } from './reservation-view-menu';
import { ViewEditSheet } from './view-edit-sheet';
import { viewIcons } from './view-icons';
import { ViewNameDialog } from './view-name-dialog';
import type { ListScreen } from './view-name-dialog';

type View = App.Data.Reservations.ReservationViewData;

export type ViewOverlay = 'new' | 'rename' | 'edit' | 'reset' | 'delete';

/**
 * The ⋮ menu inside a view's tab, for staff with `settings.manage`. It changes its own view, open or not: Rename, Edit,
 * Move left, Move right, Hide, then Reset to default (a changed built-in view) or Delete (a custom one). Hidden views
 * are listed at the end to show again. See docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
export function ViewTabMenu({
    view,
    views,
    hiddenViews,
    openKey,
    onOverlay,
}: {
    view: View;
    /** The tabs: the views that are not hidden. */
    views: View[];
    hiddenViews: View[];
    /** The key of the open tab. The server keeps the page when the menu belongs to another tab. */
    openKey: string;
    onOverlay: (overlay: ViewOverlay) => void;
}) {
    const at = views.findIndex((one) => one.key === view.key);
    const post = (url: string, data: Record<string, string> = {}) =>
        router.post(
            url,
            { ...data, open: openKey },
            { preserveScroll: true, onSuccess: () => router.flushAll() },
        );

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-xs"
                        aria-label={`${view.name} view options`}
                    />
                }
            >
                <MoreVertical />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-auto">
                <DropdownMenuItem onClick={() => onOverlay('rename')}>
                    <Pencil />
                    Rename
                </DropdownMenuItem>
                <DropdownMenuItem onClick={() => onOverlay('edit')}>
                    <SlidersHorizontal />
                    Edit
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    disabled={at <= 0}
                    onClick={() =>
                        post(move.url({ viewKey: view.key }), {
                            direction: 'left',
                        })
                    }
                >
                    <ArrowLeft />
                    Move left
                </DropdownMenuItem>
                <DropdownMenuItem
                    disabled={at === -1 || at >= views.length - 1}
                    onClick={() =>
                        post(move.url({ viewKey: view.key }), {
                            direction: 'right',
                        })
                    }
                >
                    <ArrowRight />
                    Move right
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    disabled={views.length <= 1}
                    onClick={() => post(hide.url({ viewKey: view.key }))}
                >
                    <EyeOff />
                    Hide
                </DropdownMenuItem>
                {view.isChanged && (
                    <DropdownMenuItem onClick={() => onOverlay('reset')}>
                        <RotateCcw />
                        Reset to default
                    </DropdownMenuItem>
                )}
                {!view.isBuiltin && (
                    <DropdownMenuItem
                        variant="destructive"
                        onClick={() => onOverlay('delete')}
                    >
                        <Trash2 />
                        Delete
                    </DropdownMenuItem>
                )}
                {hiddenViews.length > 0 && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuLabel>Hidden views</DropdownMenuLabel>
                            {hiddenViews.map((hidden) => {
                                const Icon = viewIcons[hidden.icon];

                                return (
                                    <DropdownMenuItem
                                        key={hidden.key}
                                        onClick={() =>
                                            post(
                                                show.url({
                                                    viewKey: hidden.key,
                                                }),
                                            )
                                        }
                                    >
                                        <Icon />
                                        Show {hidden.name}
                                    </DropdownMenuItem>
                                );
                            })}
                        </DropdownMenuGroup>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

type OverlaysProps = {
    /** The open overlay, or null. */
    overlay: ViewOverlay | null;
    /** The view the overlay changes. It stays set while the overlay closes. */
    view: View;
    onClose: () => void;
    /** Every view, hidden ones last, for Start from. */
    views: View[];
    openKey: string;
    icons: EnumOption[];
    rules: EnumOption[];
    statuses: EnumOption[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    remarkKinds: EnumOption[];
    sorts: SortOption[];
    /** The list's `filter[...]` and `sort` on screen, for a new view from This screen. */
    screen: ListScreen;
};

/** The overlays of the view menus and **+ New view**, one at a time. */
export function SavedViewOverlays({
    overlay,
    view,
    onClose,
    views,
    openKey,
    icons,
    rules,
    statuses,
    sources,
    remarkKinds,
    sorts,
    screen,
}: OverlaysProps) {
    const close = (open: boolean) => !open && onClose();

    return (
        <>
            <ViewNameDialog
                open={overlay === 'new'}
                onOpenChange={close}
                view={null}
                views={views}
                openKey={openKey}
                icons={icons}
                screen={screen}
            />
            <ViewNameDialog
                open={overlay === 'rename'}
                onOpenChange={close}
                view={view}
                views={views}
                openKey={openKey}
                icons={icons}
                screen={screen}
            />
            <ViewEditSheet
                open={overlay === 'edit'}
                onOpenChange={close}
                view={view}
                openKey={openKey}
                icons={icons}
                rules={rules}
                statuses={statuses}
                sources={sources}
                remarkKinds={remarkKinds}
                sorts={sorts}
            />
            <ViewConfirm
                open={overlay === 'reset'}
                onOpenChange={close}
                form={reset.form({ viewKey: view.key })}
                openKey={openKey}
                title={`Reset ${view.name} to its default?`}
                description="Its name, icon, filters, dates and sort go back to the default for every staff member. The tab keeps its place."
                submitLabel="Reset view"
            />
            <ViewConfirm
                open={overlay === 'delete'}
                onOpenChange={close}
                form={destroy.form({ viewKey: view.key })}
                openKey={openKey}
                title={`Delete ${view.name}?`}
                description="The tab goes for every staff member. No reservation changes."
                submitLabel="Delete view"
            />
        </>
    );
}

function ViewConfirm({
    open,
    onOpenChange,
    form,
    openKey,
    title,
    description,
    submitLabel,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    form: ReturnType<typeof reset.form>;
    openKey: string;
    title: string;
    description: string;
    submitLabel: string;
}) {
    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {description}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...form}
                    options={{ preserveScroll: true }}
                    transform={(data) => ({ ...data, open: openKey })}
                    onSuccess={() => {
                        router.flushAll();
                        onOpenChange(false);
                    }}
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
                                {submitLabel}
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
