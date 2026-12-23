import { CalendarDays, Check, ChevronDown, Lock, Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { DemoDialog, TypedText } from '@/components/pms/demo-dialog';
import type { DemoStep } from '@/components/pms/demo-dialog';
import { cn } from '@/lib/utils';

type Target =
    | 'shared'
    | 'own'
    | 'add'
    | 'calendar'
    | 'name'
    | 'dates'
    | 'states'
    | 'city'
    | 'save';
type Step = DemoStep<Target>;

/** The steps of the admins, in order. */
const adminSteps: Step[] = [
    {
        target: 'add',
        title: 'Click Add date',
        text: 'It is at the top right of this page.',
        quick: true,
    },
    {
        target: 'calendar',
        title: 'Choose a calendar',
        text: 'Use Local events for concerts, convocations and festivals. Hotels are reminded about these.',
    },
    {
        target: 'name',
        title: 'Type the name',
        text: 'Hotels see this name on their rate calendar.',
    },
    {
        target: 'dates',
        title: 'Pick the dates',
        text: 'Pick the first and last day. For one day, pick the same day twice.',
    },
    {
        target: 'states',
        title: 'Choose the states',
        text: 'Only hotels in these states see it. Leave it empty for every hotel.',
    },
    {
        target: 'city',
        title: 'Add the city',
        text: 'This is optional. It tells hotels where the event is.',
    },
    {
        target: 'save',
        title: 'Save it',
        text: 'Hotels in Sabah now see it, and are told to check their rates 60 and 14 days before.',
    },
];

/** What a property reads instead. Its own dates have no states. */
const propertyTexts: Partial<Record<Target, string>> = {
    add: 'It is at the top right of this page.',
    calendar:
        'Pick Local events or a calendar you created. Only your property sees the dates you add.',
    name: 'Your staff see this name on the rate calendar.',
    city: 'This is optional. It shows where the event is.',
    save: 'It is now on your rate calendar. With reminders on, staff are told to check rates 60 and 14 days before.',
};
const propertySteps: Step[] = [
    {
        target: 'shared',
        title: 'Show or hide Estatell calendars',
        text: 'Estatell keeps these for every hotel, so you cannot change their dates. Use the switch to show or hide one on your rate calendar.',
    },
    {
        target: 'own',
        title: 'Create your own calendar',
        text: 'This is optional. Click Add calendar to group your dates, for example Weddings. You can also use Local events.',
    },
    ...adminSteps
        .filter((step) => step.target !== 'states')
        .map((step) => ({
            ...step,
            text: propertyTexts[step.target] ?? step.text,
        })),
];

/** The parts on the page. The others are in the form. */
const pageTargets: Target[] = ['shared', 'own', 'add'];

/** A drawing of one form field. */
function DemoField({
    target,
    label,
    active,
    placeholder,
    icon,
    className,
    menu,
    children,
}: {
    target: string;
    label: string;
    active: boolean;
    placeholder: string;
    icon?: ReactNode;
    className?: string;
    /** The open list under the field. */
    menu?: ReactNode;
    /** What was filled in. Shows the placeholder while empty. */
    children?: ReactNode;
}) {
    return (
        <div className={cn('flex min-w-0 flex-col gap-1', className)}>
            <span className="text-xs font-medium">{label}</span>
            <span
                data-demo={target}
                className={cn(
                    'flex h-8 items-center gap-1.5 rounded-lg border bg-background px-2 text-xs transition-shadow',
                    active && 'border-ring ring-3 ring-ring/50',
                )}
            >
                <span className="min-w-0 flex-1 truncate">
                    {children ?? (
                        <span className="text-muted-foreground">
                            {placeholder}
                        </span>
                    )}
                </span>
                {icon}
            </span>
            {menu && <span className="relative h-0">{menu}</span>}
        </div>
    );
}

function DemoButton({
    target,
    active,
    outline = false,
    children,
}: {
    target: string;
    active: boolean;
    outline?: boolean;
    children: ReactNode;
}) {
    return (
        <span
            data-demo={target}
            className={cn(
                'flex h-8 shrink-0 items-center gap-1 rounded-lg px-3 text-xs font-medium transition-transform',
                outline
                    ? 'border bg-background'
                    : 'bg-primary text-primary-foreground',
                active && 'scale-95 ring-3 ring-ring/50',
            )}
        >
            {children}
        </span>
    );
}

/** The Estatell calendars a property sees, with the switch the cursor turns off. */
function DemoCalendars({ hidden }: { hidden: boolean }) {
    return (
        <div className="grid grid-cols-2 gap-3 text-xs">
            <div
                className={cn(
                    'flex min-w-0 flex-col gap-2 rounded-lg border bg-background p-3 transition-shadow',
                    hidden && 'border-ring ring-3 ring-ring/50',
                )}
            >
                <span className="truncate font-medium">School holidays</span>
                <span className="flex items-center gap-1 text-muted-foreground">
                    <Lock className="size-3 shrink-0" />
                    <span className="truncate">Kept by Estatell</span>
                </span>
                <span className="flex items-center justify-between gap-2">
                    <span className="truncate text-muted-foreground">
                        {hidden ? 'Hidden' : 'Shown'}
                    </span>
                    <span
                        data-demo="shared"
                        className={cn(
                            'flex h-4 w-7 shrink-0 items-center rounded-full p-0.5 transition-colors',
                            hidden ? 'bg-input' : 'bg-primary',
                        )}
                    >
                        <span
                            className={cn(
                                'size-3 rounded-full bg-background transition-transform',
                                !hidden && 'translate-x-3',
                            )}
                        />
                    </span>
                </span>
            </div>
            <div className="flex min-w-0 flex-col gap-2 rounded-lg border bg-background p-3">
                <span className="truncate font-medium">Local events</span>
                <span className="flex items-center gap-1 text-muted-foreground">
                    <Plus className="size-3 shrink-0" />
                    <span className="truncate">Add your dates</span>
                </span>
            </div>
        </div>
    );
}

/** The page before and after adding, drawn small. */
function DemoPage({
    active,
    added,
    forProperty,
}: {
    /** The part the cursor has clicked. */
    active: Target | null;
    added: boolean;
    forProperty: boolean;
}) {
    return (
        <div className="flex h-full flex-col gap-4 p-4">
            <div className="flex items-center justify-between gap-2">
                <span className="truncate text-sm font-semibold">
                    Holidays and events
                </span>
                <span className="flex shrink-0 gap-2">
                    {forProperty && (
                        <DemoButton
                            target="own"
                            active={active === 'own'}
                            outline
                        >
                            Add calendar
                        </DemoButton>
                    )}
                    <DemoButton target="add" active={active === 'add'}>
                        <Plus className="size-3" />
                        Add date
                    </DemoButton>
                </span>
            </div>
            {forProperty && !added && (
                <DemoCalendars hidden={active === 'shared'} />
            )}
            <div className="flex flex-col overflow-hidden rounded-lg border bg-background">
                {added && (
                    <div className="flex animate-in items-center gap-3 bg-success/10 p-3 duration-500 fade-in slide-in-from-top-2 motion-reduce:animate-none">
                        <span className="flex size-9 shrink-0 flex-col items-center justify-center rounded-md bg-background text-xs leading-tight">
                            <span className="font-semibold">29</span>
                            Nov
                        </span>
                        <span className="flex min-w-0 flex-col text-xs">
                            <span className="truncate font-medium">
                                UMS Convocation
                            </span>
                            <span className="truncate text-muted-foreground">
                                {forProperty
                                    ? 'Kota Kinabalu'
                                    : 'Kota Kinabalu, Sabah'}
                            </span>
                        </span>
                    </div>
                )}
                {(added || forProperty ? [0, 1] : [0, 1, 2]).map((row) => (
                    <div
                        key={row}
                        className="flex items-center gap-3 border-t p-3 first:border-t-0"
                    >
                        <span className="size-9 shrink-0 rounded-md bg-muted" />
                        <span className="flex flex-1 flex-col gap-1.5">
                            <span className="h-2 w-1/2 rounded-full bg-muted" />
                            <span className="h-2 w-1/3 rounded-full bg-muted" />
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

/** The Add date form, drawn small and filled in up to the current step. */
function DemoForm({
    steps,
    step,
    clicked,
    typing,
    forProperty,
}: {
    steps: Step[];
    step: number;
    clicked: boolean;
    typing: boolean;
    forProperty: boolean;
}) {
    const field = (target: Target) => {
        const own = steps.findIndex((item) => item.target === target);

        return {
            target,
            active: step === own && clicked,
            filled: step > own || (step === own && clicked),
        };
    };
    const text = (own: { active: boolean; filled: boolean }, value: string) =>
        !own.filled ? undefined : own.active && typing ? (
            <TypedText text={value} />
        ) : (
            value
        );
    const calendar = field('calendar');
    const name = field('name');
    const dates = field('dates');
    const states = field('states');
    const city = field('city');

    return (
        <div className="flex h-full flex-col gap-4 p-4">
            <span className="text-sm font-semibold">Add holiday or event</span>
            <div className="grid grid-cols-2 gap-3">
                <DemoField
                    {...calendar}
                    label="Calendar"
                    placeholder="Choose a calendar"
                    icon={<ChevronDown className="size-3 shrink-0" />}
                    menu={
                        forProperty &&
                        calendar.active && (
                            <span className="absolute inset-x-0 top-0 flex flex-col gap-0.5 rounded-lg border bg-popover p-1 text-xs shadow-md">
                                <span className="flex items-center justify-between rounded-md bg-muted px-2 py-1.5">
                                    Local events
                                    <Check className="size-3" />
                                </span>
                                <span className="px-2 py-1.5">Weddings</span>
                            </span>
                        )
                    }
                >
                    {calendar.filled ? 'Local events' : undefined}
                </DemoField>
                <DemoField {...name} label="Name" placeholder="Name">
                    {text(name, 'UMS Convocation')}
                </DemoField>
                <DemoField
                    {...dates}
                    label="Dates"
                    placeholder="Pick dates"
                    icon={<CalendarDays className="size-3 shrink-0" />}
                >
                    {dates.filled ? '29 Nov 2027' : undefined}
                </DemoField>
                {!forProperty && (
                    <DemoField
                        {...states}
                        label="States"
                        placeholder="Everywhere"
                    >
                        {states.filled ? (
                            <span className="rounded bg-muted px-1.5 py-0.5 font-medium">
                                Sabah
                            </span>
                        ) : undefined}
                    </DemoField>
                )}
                <DemoField
                    {...city}
                    label="City (optional)"
                    placeholder="City"
                    className={forProperty ? undefined : 'col-span-2'}
                >
                    {text(city, 'Kota Kinabalu')}
                </DemoField>
            </div>
            <div className="mt-auto flex justify-end">
                <DemoButton target="save" active={false}>
                    Add date
                </DemoButton>
            </div>
        </div>
    );
}

/**
 * Shows a first-time user how to add a holiday or event. `onTry` opens the real form.
 */
export function MarketDateDemo({
    forProperty,
    onTry,
}: {
    forProperty: boolean;
    onTry: () => void;
}) {
    const steps = forProperty ? propertySteps : adminSteps;

    return (
        <DemoDialog
            title="How to add a holiday or event"
            steps={steps}
            onTry={onTry}
            drawing={({ step, clicked, still, ended }) =>
                pageTargets.includes(steps[step].target) || ended ? (
                    <DemoPage
                        active={clicked ? steps[step].target : null}
                        added={ended}
                        forProperty={forProperty}
                    />
                ) : (
                    <DemoForm
                        steps={steps}
                        step={step}
                        clicked={clicked}
                        typing={!still}
                        forProperty={forProperty}
                    />
                )
            }
        />
    );
}
