import { router, useForm } from '@inertiajs/react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { store, update } from '@/routes/reservations/views';
import { viewIcons } from './view-icons';

type View = App.Data.Reservations.ReservationViewData;

/** The list's `filter[...]` and `sort`, which the server reads like the list. */
export type ListScreen = {
    filter?: Record<string, string>;
    sort?: string;
    group_by?: string;
};

/** The Start from value that copies the filters, dates, sort and grouping on screen. */
const THIS_SCREEN = 'screen';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The view to rename, or null for a new view. */
    view: View | null;
    /** New view only: the views it can start from. */
    views: View[];
    /** The key of the open tab. Renaming another tab keeps the page. */
    openKey: string;
    icons: EnumOption[];
    /** New view only: what is on screen, for This screen. */
    screen: ListScreen;
    /** New view only: false when the dates on screen are no quick date, so This screen cannot be picked. */
    canSaveScreen: boolean;
};

function ViewNameForm({
    open,
    onOpenChange,
    view,
    views,
    openKey,
    icons,
    screen,
    canSaveScreen,
}: Props) {
    const form = useForm({
        name: view?.name ?? '',
        icon: view?.icon ?? 'star',
        start_from: canSaveScreen ? THIS_SCREEN : openKey,
    });

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                router.flushAll();
                onOpenChange(false);
            },
        };

        if (view) {
            form.transform(({ name, icon }) => ({ name, icon, open: openKey }));
            form.put(update.url({ viewKey: view.key }), options);

            return;
        }

        // A view's tab with no other filter is the view as saved.
        form.transform(({ name, icon, start_from }) => ({
            name,
            icon,
            ...(start_from === THIS_SCREEN
                ? screen
                : { filter: { tab: start_from } }),
        }));
        form.post(store.url(), options);
    };

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open={open}
            onOpenChange={onOpenChange}
            title={view ? `Rename ${view.name}` : 'New view'}
            description={
                view
                    ? undefined
                    : 'A new tab for every staff member. Change it later from the toolbar.'
            }
            errors={form.errors}
            processing={form.processing}
            submitLabel={view ? 'Save' : 'Save view'}
            onSubmit={submit}
        >
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="view-name">Name</FieldLabel>
                <Input
                    id="view-name"
                    name="name"
                    placeholder="e.g. VIP arrivals"
                    maxLength={40}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!form.errors.name}
                    autoFocus
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            {!view && (
                <Field data-invalid={!!form.errors.start_from}>
                    <FieldLabel htmlFor="view-start-from">
                        Start from
                    </FieldLabel>
                    <EnumSelect
                        id="view-start-from"
                        name="start_from"
                        options={[
                            {
                                value: THIS_SCREEN,
                                label: 'This screen',
                                disabled: !canSaveScreen,
                                description: canSaveScreen
                                    ? undefined
                                    : 'Pick a quick date first',
                            },
                            ...views.map((one) => {
                                const Icon = viewIcons[one.icon];

                                return {
                                    value: one.key,
                                    label: one.name,
                                    icon: <Icon aria-hidden />,
                                };
                            }),
                        ]}
                        value={form.data.start_from}
                        onValueChange={(from) =>
                            form.setData('start_from', from)
                        }
                    />
                    <FieldDescription>
                        {form.data.start_from === THIS_SCREEN
                            ? 'Copies the filters, dates and sort you see now. The search is not saved.'
                            : 'Copies the filters, dates and sort saved in that view.'}
                    </FieldDescription>
                    <FieldError>{form.errors.start_from}</FieldError>
                </Field>
            )}
            <ViewIconField
                icons={icons}
                value={form.data.icon}
                onChange={(icon) => form.setData('icon', icon)}
                error={form.errors.icon}
            />
        </FormOverlay>
    );
}

/** The icon grid of a view: one toggle per `ReservationViewIcon`. */
function ViewIconField({
    icons,
    value,
    onChange,
    error,
}: {
    icons: EnumOption[];
    value: App.Enums.ReservationViewIcon;
    onChange: (icon: App.Enums.ReservationViewIcon) => void;
    error?: string;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel id="view-icon-label">Icon</FieldLabel>
            <ToggleGroup
                variant="outline"
                size="sm"
                spacing={1}
                className="max-w-full flex-wrap"
                value={[value]}
                onValueChange={(next) =>
                    next[0] &&
                    onChange(next[0] as App.Enums.ReservationViewIcon)
                }
                aria-labelledby="view-icon-label"
            >
                {icons.map((option) => {
                    const Icon =
                        viewIcons[
                            option.value as App.Enums.ReservationViewIcon
                        ];

                    return (
                        <ToggleGroupItem
                            key={option.value}
                            value={option.value}
                            aria-label={option.label}
                            title={option.label}
                        >
                            <Icon aria-hidden />
                        </ToggleGroupItem>
                    );
                })}
            </ToggleGroup>
            <FieldError>{error}</FieldError>
        </Field>
    );
}

/** Create a view from the screen or another view, or rename one. The form starts fresh each time the Dialog opens. */
export function ViewNameDialog(props: Props) {
    const key = useFreshOnOpen(props.open);

    return (
        <ViewNameForm key={`${key}-${props.view?.key ?? 'new'}`} {...props} />
    );
}
