import { Form, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    EyeOff,
    MoreVertical,
    Pencil,
    Plus,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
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
import { destroy, hide, move, show } from '@/routes/reservations/views';
import type { SortOption } from './reservation-view-menu';
import { ViewEditSheet } from './view-edit-sheet';
import { viewIcons } from './view-icons';
import { ViewNameDialog } from './view-name-dialog';

type View = App.Data.Reservations.ReservationViewData;

type Props = {
    /** The tabs: the views that are not hidden. */
    views: View[];
    openView: View;
    hiddenViews: View[];
    icons: EnumOption[];
    rules: EnumOption[];
    statuses: EnumOption[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    remarkKinds: EnumOption[];
    sorts: SortOption[];
    /** The list's `filter[...]` and `sort` on screen, for Save this screen as a view. */
    screen: { filter?: Record<string, string>; sort?: string };
};

type Overlay = 'new' | 'rename' | 'edit' | 'delete' | null;

/**
 * The controls after the tabs, for staff with `settings.manage`: the ⋮ menu of the open view (Rename, Edit, Move left,
 * Move right, Hide, Delete) and **+ New view** (save the screen as a view, and show a hidden view). One overlay at a
 * time. See docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
export function SavedViewControls({
    views,
    openView,
    hiddenViews,
    icons,
    rules,
    statuses,
    sources,
    remarkKinds,
    sorts,
    screen,
}: Props) {
    const [overlay, setOverlay] = useState<Overlay>(null);
    const at = views.findIndex((view) => view.key === openView.key);
    const post = (url: string, data: Record<string, string> = {}) =>
        router.post(url, data, { preserveScroll: true });
    const close = (open: boolean) => !open && setOverlay(null);

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger
                    render={
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label={`${openView.name} view options`}
                        />
                    }
                >
                    <MoreVertical />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-auto">
                    <DropdownMenuItem onClick={() => setOverlay('rename')}>
                        <Pencil />
                        Rename
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => setOverlay('edit')}>
                        <SlidersHorizontal />
                        Edit
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        disabled={at <= 0}
                        onClick={() =>
                            post(move.url({ viewKey: openView.key }), {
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
                            post(move.url({ viewKey: openView.key }), {
                                direction: 'right',
                            })
                        }
                    >
                        <ArrowRight />
                        Move right
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        disabled={views.length <= 1 || openView.isHidden}
                        onClick={() =>
                            post(hide.url({ viewKey: openView.key }))
                        }
                    >
                        <EyeOff />
                        Hide
                    </DropdownMenuItem>
                    {!openView.isBuiltin && (
                        <DropdownMenuItem
                            variant="destructive"
                            onClick={() => setOverlay('delete')}
                        >
                            <Trash2 />
                            Delete
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <DropdownMenu>
                <DropdownMenuTrigger
                    render={<Button type="button" variant="ghost" size="sm" />}
                >
                    <Plus />
                    New view
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-auto">
                    <DropdownMenuItem onClick={() => setOverlay('new')}>
                        <Plus />
                        Save this screen as a view…
                    </DropdownMenuItem>
                    {hiddenViews.length > 0 && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuGroup>
                                <DropdownMenuLabel>
                                    Hidden views
                                </DropdownMenuLabel>
                                {hiddenViews.map((view) => {
                                    const Icon = viewIcons[view.icon];

                                    return (
                                        <DropdownMenuItem
                                            key={view.key}
                                            onClick={() =>
                                                post(
                                                    show.url({
                                                        viewKey: view.key,
                                                    }),
                                                )
                                            }
                                        >
                                            <Icon />
                                            Show {view.name}
                                        </DropdownMenuItem>
                                    );
                                })}
                            </DropdownMenuGroup>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <ViewNameDialog
                open={overlay === 'new' || overlay === 'rename'}
                onOpenChange={close}
                view={overlay === 'rename' ? openView : null}
                icons={icons}
                screen={screen}
            />
            <ViewEditSheet
                open={overlay === 'edit'}
                onOpenChange={close}
                view={openView}
                icons={icons}
                rules={rules}
                statuses={statuses}
                sources={sources}
                remarkKinds={remarkKinds}
                sorts={sorts}
            />
            <AlertDialog open={overlay === 'delete'} onOpenChange={close}>
                <AlertDialogContent>
                    <Form
                        {...destroy.form({ viewKey: openView.key })}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setOverlay(null)}
                    >
                        {({ processing }) => (
                            <>
                                <AlertDialogHeader>
                                    <AlertDialogTitle>
                                        Delete {openView.name}?
                                    </AlertDialogTitle>
                                    <AlertDialogDescription>
                                        The tab goes for every staff member. No
                                        reservation changes.
                                    </AlertDialogDescription>
                                </AlertDialogHeader>
                                <AlertDialogFooter>
                                    <AlertDialogCancel>
                                        Cancel
                                    </AlertDialogCancel>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                        focusableWhenDisabled
                                    >
                                        {processing && (
                                            <Spinner data-icon="inline-start" />
                                        )}
                                        Delete view
                                    </Button>
                                </AlertDialogFooter>
                            </>
                        )}
                    </Form>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
