import { useForm } from '@inertiajs/react';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { store, update } from '@/routes/reservations/views';
import { viewIcons } from './view-icons';

type View = App.Data.Reservations.ReservationViewData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The view to rename, or null to save the screen as a new view. */
    view: View | null;
    icons: EnumOption[];
    /** New view only: the list's `filter[...]` and `sort` on screen, which the server reads like the list. */
    screen?: { filter?: Record<string, string>; sort?: string };
};

function ViewNameForm({ open, onOpenChange, view, icons, screen }: Props) {
    const form = useForm({
        name: view?.name ?? '',
        icon: view?.icon ?? 'star',
    });

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (view) {
            form.put(update.url({ viewKey: view.key }), options);

            return;
        }

        form.transform((data) => ({ ...data, ...screen }));
        form.post(store.url(), options);
    };

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open={open}
            onOpenChange={onOpenChange}
            title={view ? `Rename ${view.name}` : 'Save as a view'}
            description={
                view
                    ? undefined
                    : 'A new tab with the filters, dates and sort on screen. Dates count from the business date.'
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
export function ViewIconField({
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

/** Save the screen as a view, or rename one. The form starts fresh each time the Dialog opens. */
export function ViewNameDialog(props: Props) {
    const key = useFreshOnOpen(props.open);

    return (
        <ViewNameForm key={`${key}-${props.view?.key ?? 'new'}`} {...props} />
    );
}
