import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, MoreHorizontal, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { FieldDescription, FieldError } from '@/components/ui/field';
import {
    Popover,
    PopoverContent,
    PopoverHeader,
    PopoverTitle,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';
import { update } from '@/routes/settings/rate-plans/activities';
import {
    activityCards,
    activityRows,
    dayCount,
    dayHint,
    rowOwners,
    toggleDay,
} from './activity-days';
import type { ActivityCard, ActivityDay } from './activity-days';

type RatePlan = App.Data.Rates.RatePlanData;
type Activity = App.Data.Rates.RatePlanActivityData;
type Facility = App.Data.Rates.RatePlanActivityFacilityData;
type Option = { value: string; label: string };

const anySession = 'Any session';

/**
 * The activities a package suggests on the booking form: one compact row per activity (as Bookinglayer lists them), its
 * stay days as small chips, and for each picked day a session (or any session, picked on the booking) and Included or
 * Optional, set in the day's popover. They only pre-fill the
 * form; staff tick or untick each one and nothing is booked until they save the booking.
 * See docs/09-packages/03-package-activities.md#settings.
 */
export function ActivitiesForm({
    ratePlan,
    activities,
    facilities,
}: {
    ratePlan: RatePlan;
    activities: Activity[];
    facilities: Facility[];
}) {
    const form = useForm<{ cards: ActivityCard[] }>({
        cards: activityCards(activities),
    });
    const [nextKey, setNextKey] = useState(0);
    const guard = useUnsavedChanges(form.isDirty);
    const cards = form.data.cards;
    const errors = form.errors as Record<string, string | undefined>;
    // The server names errors by saved row (`activities.3.facility_session_id`); find the card and day of each row.
    const owners = rowOwners(cards);
    const error = (cardKey: string, dayOffset: number | null, field: string) =>
        owners
            .map((owner, index) => ({ owner, index }))
            .filter(
                ({ owner }) =>
                    owner.cardKey === cardKey &&
                    (dayOffset === null || owner.dayOffset === dayOffset),
            )
            .map(({ index }) => errors[`activities.${index}.${field}`])
            .find(Boolean);
    const days = dayCount(ratePlan.fixedNights, cards);

    const facilityOptions: Option[] = facilities.map((facility) => ({
        value: String(facility.id),
        label: facility.active ? facility.name : `${facility.name} (inactive)`,
    }));
    const sessionOptions = (facilityId: string): Option[] =>
        (
            facilities.find((facility) => String(facility.id) === facilityId)
                ?.sessions ?? []
        ).map((session) => ({
            value: String(session.id),
            label: `${session.startsAt}–${session.endsAt}`,
        }));
    const firstActive = facilities.find((facility) => facility.active);

    const setCards = (next: ActivityCard[]) => form.setData('cards', next);

    const setCard = (index: number, card: ActivityCard) =>
        setCards(
            cards.map((current, position) =>
                position === index ? card : current,
            ),
        );

    const setDay = (
        index: number,
        dayOffset: number,
        values: Partial<ActivityDay>,
    ) =>
        setCard(index, {
            ...cards[index],
            days: cards[index].days.map((day) =>
                day.dayOffset === dayOffset ? { ...day, ...values } : day,
            ),
        });

    const addCard = () => {
        setCards([
            ...cards,
            {
                key: `new-${nextKey}`,
                facility_id: firstActive ? String(firstActive.id) : '',
                days: [
                    {
                        id: null,
                        dayOffset: 0,
                        facility_session_id: '',
                        is_default_selected: true,
                    },
                ],
            },
        ]);
        setNextKey(nextKey + 1);
    };

    const moveCard = (index: number, step: -1 | 1) => {
        const next = [...cards];
        [next[index], next[index + step]] = [next[index + step], next[index]];
        setCards(next);
    };

    const addButton = (
        <Button
            type="button"
            variant="outline"
            onClick={addCard}
            disabled={!firstActive}
        >
            <Plus data-icon="inline-start" />
            Add activity
        </Button>
    );

    const save = (onSaved?: () => void) => {
        form.transform((data) => ({
            activities: activityRows(data.cards),
        }));
        form.put(update.url({ ratePlan: ratePlan.id }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.setDefaults();
                onSaved?.();
            },
        });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        save();
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-6">
            {cards.length === 0 ? (
                <EmptyState
                    title="No activities"
                    description={
                        firstActive
                            ? 'Add the tours and activities this package comes with, such as a river safari on day 2. The booking form ticks them for staff to confirm.'
                            : 'Add an activity in Settings › Facilities first.'
                    }
                    action={addButton}
                />
            ) : (
                <div className="flex flex-col gap-3">
                    <div className="flex flex-col divide-y rounded-lg border">
                        {cards.map((card, index) => {
                            const name =
                                facilityOptions.find(
                                    (option) =>
                                        option.value === card.facility_id,
                                )?.label ?? 'Activity';
                            const sessions = sessionOptions(card.facility_id);

                            return (
                                <section
                                    key={card.key}
                                    aria-label={name}
                                    className="flex flex-col gap-1 px-3 py-2"
                                >
                                    <div className="flex flex-wrap items-center gap-3">
                                        <SearchableSelect
                                            aria-label="Activity"
                                            className="w-60 max-w-full"
                                            options={facilityOptions}
                                            value={card.facility_id}
                                            onValueChange={(value) =>
                                                setCard(index, {
                                                    ...card,
                                                    facility_id: value,
                                                    days: card.days.map(
                                                        (day) => ({
                                                            ...day,
                                                            facility_session_id:
                                                                '',
                                                        }),
                                                    ),
                                                })
                                            }
                                            invalid={
                                                !!error(
                                                    card.key,
                                                    null,
                                                    'facility_id',
                                                )
                                            }
                                            clearable={false}
                                        />
                                        <div
                                            role="group"
                                            aria-label={`Days of ${name}`}
                                            className="flex flex-1 flex-wrap gap-1.5"
                                        >
                                            {Array.from(
                                                { length: days },
                                                (_, dayOffset) => (
                                                    <DayChip
                                                        key={dayOffset}
                                                        activity={name}
                                                        label={
                                                            dayHint(
                                                                dayOffset,
                                                                ratePlan.fixedNights,
                                                            ) ||
                                                            `Day ${dayOffset + 1}`
                                                        }
                                                        dayNumber={
                                                            dayOffset + 1
                                                        }
                                                        day={card.days.find(
                                                            (candidate) =>
                                                                candidate.dayOffset ===
                                                                dayOffset,
                                                        )}
                                                        sessions={sessions}
                                                        error={error(
                                                            card.key,
                                                            dayOffset,
                                                            'facility_session_id',
                                                        )}
                                                        onToggle={() =>
                                                            setCard(
                                                                index,
                                                                toggleDay(
                                                                    card,
                                                                    dayOffset,
                                                                ),
                                                            )
                                                        }
                                                        onChange={(values) =>
                                                            setDay(
                                                                index,
                                                                dayOffset,
                                                                values,
                                                            )
                                                        }
                                                    />
                                                ),
                                            )}
                                        </div>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger
                                                render={
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        aria-label={`Actions for ${name}`}
                                                    />
                                                }
                                            >
                                                <MoreHorizontal />
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="end"
                                                className="w-auto"
                                            >
                                                <DropdownMenuItem
                                                    disabled={index === 0}
                                                    onClick={() =>
                                                        moveCard(index, -1)
                                                    }
                                                >
                                                    <ArrowUp />
                                                    Move up
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    disabled={
                                                        index ===
                                                        cards.length - 1
                                                    }
                                                    onClick={() =>
                                                        moveCard(index, 1)
                                                    }
                                                >
                                                    <ArrowDown />
                                                    Move down
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    variant="destructive"
                                                    onClick={() =>
                                                        setCards(
                                                            cards.filter(
                                                                (_, position) =>
                                                                    position !==
                                                                    index,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                    Remove
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                    {card.days.length === 0 && (
                                        <FieldDescription className="text-warning">
                                            Pick at least one day, or the
                                            activity is not saved.
                                        </FieldDescription>
                                    )}
                                    <FieldError>
                                        {error(card.key, null, 'facility_id') ??
                                            error(card.key, null, 'day_offset')}
                                    </FieldError>
                                </section>
                            );
                        })}
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            Click a day to add it, and a picked day to set its
                            session. <strong>Included</strong> (solid) starts
                            ticked on the booking form;{' '}
                            <strong>Optional</strong> (dashed) starts unticked.
                            Ticked activities are booked In package, with no
                            charge; add their revenue on the Inclusions tab.
                        </p>
                        {addButton}
                    </div>
                </div>
            )}
            <FieldError>{errors.activities}</FieldError>
            <footer className="flex justify-end gap-2">
                <Button
                    type="submit"
                    disabled={form.processing}
                    focusableWhenDisabled
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    Save activities
                </Button>
            </footer>
            <UnsavedChangesDialog
                guard={guard}
                name={ratePlan.name}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </form>
    );
}

/**
 * One stay day of an activity, as a small chip: its label ("Arr", "Day 2", "Dep") and, when picked, its session start
 * ("16:20", or "Any"). A picked Included day is solid, an Optional day dashed. Clicking a day not picked adds it;
 * clicking a picked day opens its session, Included or Optional, and Remove.
 */
function DayChip({
    activity,
    label,
    dayNumber,
    day,
    sessions,
    error,
    onToggle,
    onChange,
}: {
    activity: string;
    label: string;
    dayNumber: number;
    day: ActivityDay | undefined;
    sessions: Option[];
    error: string | undefined;
    onToggle: () => void;
    onChange: (values: Partial<ActivityDay>) => void;
}) {
    const chip = 'h-12 w-14 flex-col gap-0 px-1 text-xs';

    if (day === undefined) {
        return (
            <Button
                type="button"
                variant="outline"
                aria-pressed={false}
                aria-label={`Add ${activity} on day ${dayNumber}`}
                className={cn(chip, 'text-muted-foreground')}
                onClick={onToggle}
            >
                {label}
            </Button>
        );
    }

    const session = sessions.find(
        (option) => option.value === day.facility_session_id,
    );
    const time = session ? session.label.split('–')[0] : 'Any';
    const kind = day.is_default_selected ? 'Included' : 'Optional';

    return (
        <Popover>
            <PopoverTrigger
                render={
                    <Button
                        type="button"
                        variant="outline"
                        aria-pressed
                        aria-label={`${activity}, day ${dayNumber}: ${session ? session.label : anySession}, ${kind}. Change`}
                        aria-invalid={!!error}
                        className={cn(
                            chip,
                            'border-primary font-medium',
                            day.is_default_selected
                                ? 'bg-primary/10'
                                : 'border-dashed',
                        )}
                    />
                }
            >
                <span>{label}</span>
                <span className="font-normal tabular-nums">{time}</span>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-64">
                <PopoverHeader>
                    <PopoverTitle>
                        {activity}, day {dayNumber}
                    </PopoverTitle>
                </PopoverHeader>
                <EnumSelect
                    aria-label={`Session on day ${dayNumber}`}
                    options={sessions}
                    allLabel={anySession}
                    value={day.facility_session_id}
                    onValueChange={(value) =>
                        onChange({ facility_session_id: value })
                    }
                    aria-invalid={!!error}
                />
                <FieldError>{error}</FieldError>
                <ToggleGroup
                    variant="outline"
                    size="sm"
                    spacing={0}
                    aria-label={`On the booking form, day ${dayNumber}`}
                    value={[day.is_default_selected ? 'included' : 'optional']}
                    onValueChange={(values: string[]) =>
                        values[0] &&
                        onChange({
                            is_default_selected: values[0] === 'included',
                        })
                    }
                >
                    <ToggleGroupItem value="included">Included</ToggleGroupItem>
                    <ToggleGroupItem value="optional">Optional</ToggleGroupItem>
                </ToggleGroup>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="self-start"
                    onClick={onToggle}
                >
                    <Trash2 data-icon="inline-start" />
                    Not on day {dayNumber}
                </Button>
            </PopoverContent>
        </Popover>
    );
}
