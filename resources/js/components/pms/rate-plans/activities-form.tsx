import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { FieldDescription, FieldError } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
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
 * The activities a package suggests on the booking form: one card per activity, its stay days picked as chips, and for
 * each picked day a session (or any session, picked on the booking) and Included or Optional. They only pre-fill the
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
                    {cards.map((card, index) => (
                        <section
                            key={card.key}
                            aria-label={
                                facilityOptions.find(
                                    (option) =>
                                        option.value === card.facility_id,
                                )?.label ?? 'Activity'
                            }
                            className="flex flex-col gap-4 rounded-lg border p-4"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="flex min-w-0 flex-col gap-1">
                                    <EnumSelect
                                        aria-label="Activity"
                                        className="w-64 max-w-full"
                                        options={facilityOptions}
                                        value={card.facility_id}
                                        onValueChange={(value) =>
                                            setCard(index, {
                                                ...card,
                                                facility_id: value,
                                                days: card.days.map((day) => ({
                                                    ...day,
                                                    facility_session_id: '',
                                                })),
                                            })
                                        }
                                        aria-invalid={
                                            !!error(
                                                card.key,
                                                null,
                                                'facility_id',
                                            )
                                        }
                                    />
                                    <FieldError>
                                        {error(card.key, null, 'facility_id')}
                                    </FieldError>
                                </div>
                                <div className="flex gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Move up"
                                        disabled={index === 0}
                                        onClick={() => moveCard(index, -1)}
                                    >
                                        <ArrowUp />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Move down"
                                        disabled={index === cards.length - 1}
                                        onClick={() => moveCard(index, 1)}
                                    >
                                        <ArrowDown />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Remove activity"
                                        onClick={() =>
                                            setCards(
                                                cards.filter(
                                                    (_, position) =>
                                                        position !== index,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </div>
                            <div className="flex flex-col gap-2">
                                <span className="text-sm font-medium">
                                    Days
                                </span>
                                <ToggleGroup
                                    multiple
                                    variant="outline"
                                    className="flex-wrap"
                                    aria-label="Stay days"
                                    value={card.days.map((day) =>
                                        String(day.dayOffset),
                                    )}
                                    onValueChange={(values: string[]) => {
                                        const picked = new Set(
                                            card.days.map((day) =>
                                                String(day.dayOffset),
                                            ),
                                        );
                                        const changed =
                                            values.find(
                                                (value) => !picked.has(value),
                                            ) ??
                                            [...picked].find(
                                                (value) =>
                                                    !values.includes(value),
                                            );

                                        if (changed !== undefined) {
                                            setCard(
                                                index,
                                                toggleDay(
                                                    card,
                                                    Number(changed),
                                                ),
                                            );
                                        }
                                    }}
                                >
                                    {Array.from(
                                        { length: days },
                                        (_, dayOffset) => (
                                            <ToggleGroupItem
                                                key={dayOffset}
                                                value={String(dayOffset)}
                                                aria-label={`Day ${dayOffset + 1}`}
                                            >
                                                Day {dayOffset + 1}
                                                {dayHint(
                                                    dayOffset,
                                                    ratePlan.fixedNights,
                                                ) && (
                                                    <span className="text-muted-foreground">
                                                        {dayHint(
                                                            dayOffset,
                                                            ratePlan.fixedNights,
                                                        )}
                                                    </span>
                                                )}
                                            </ToggleGroupItem>
                                        ),
                                    )}
                                </ToggleGroup>
                                {card.days.length === 0 && (
                                    <FieldDescription className="text-warning">
                                        Pick at least one day, or the activity
                                        is not saved.
                                    </FieldDescription>
                                )}
                                <FieldError>
                                    {error(card.key, null, 'day_offset')}
                                </FieldError>
                            </div>
                            {card.days.length > 0 && (
                                <div className="flex flex-col divide-y rounded-md border">
                                    {card.days.map((day) => (
                                        <div
                                            key={day.dayOffset}
                                            className="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2"
                                        >
                                            <span className="w-20 text-sm font-medium">
                                                Day {day.dayOffset + 1}
                                                {dayHint(
                                                    day.dayOffset,
                                                    ratePlan.fixedNights,
                                                ) && (
                                                    <span className="font-normal text-muted-foreground">
                                                        {' · '}
                                                        {dayHint(
                                                            day.dayOffset,
                                                            ratePlan.fixedNights,
                                                        )}
                                                    </span>
                                                )}
                                            </span>
                                            <div className="flex flex-col gap-1">
                                                <EnumSelect
                                                    aria-label={`Session on day ${day.dayOffset + 1}`}
                                                    className="w-44"
                                                    options={sessionOptions(
                                                        card.facility_id,
                                                    )}
                                                    allLabel={anySession}
                                                    value={
                                                        day.facility_session_id
                                                    }
                                                    onValueChange={(value) =>
                                                        setDay(
                                                            index,
                                                            day.dayOffset,
                                                            {
                                                                facility_session_id:
                                                                    value,
                                                            },
                                                        )
                                                    }
                                                    aria-invalid={
                                                        !!error(
                                                            card.key,
                                                            day.dayOffset,
                                                            'facility_session_id',
                                                        )
                                                    }
                                                />
                                                <FieldError>
                                                    {error(
                                                        card.key,
                                                        day.dayOffset,
                                                        'facility_session_id',
                                                    )}
                                                </FieldError>
                                            </div>
                                            <ToggleGroup
                                                variant="outline"
                                                size="sm"
                                                spacing={0}
                                                aria-label={`On the booking form, day ${day.dayOffset + 1}`}
                                                value={[
                                                    day.is_default_selected
                                                        ? 'included'
                                                        : 'optional',
                                                ]}
                                                onValueChange={(
                                                    values: string[],
                                                ) =>
                                                    values[0] &&
                                                    setDay(
                                                        index,
                                                        day.dayOffset,
                                                        {
                                                            is_default_selected:
                                                                values[0] ===
                                                                'included',
                                                        },
                                                    )
                                                }
                                            >
                                                <ToggleGroupItem value="included">
                                                    Included
                                                </ToggleGroupItem>
                                                <ToggleGroupItem value="optional">
                                                    Optional
                                                </ToggleGroupItem>
                                            </ToggleGroup>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </section>
                    ))}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            Day 1 is the arrival day. <strong>Included</strong>{' '}
                            starts ticked on the booking form and{' '}
                            <strong>Optional</strong> starts unticked; staff can
                            change either. <strong>Any session</strong> lets
                            staff pick the time on the booking. Ticked
                            activities are booked In package, with no charge;
                            add the activity&apos;s revenue on the Inclusions
                            tab.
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
