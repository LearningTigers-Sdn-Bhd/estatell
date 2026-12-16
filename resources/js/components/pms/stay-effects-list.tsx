import { DatePicker } from '@/components/pms/date-picker';
import { formatDate } from '@/components/pms/date-text';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Effect = App.Data.Reservations.StayEffectData;

export type StayChoiceOutcome = 'move' | 'keep' | 'drop';

/** What staff picked for one row, in place of the suggestion. */
export type StayChoice = {
    outcome: StayChoiceOutcome;
    date: string;
    overbook: boolean;
};

/** One row of the `stay_choices` the form sends. */
export type StayChoicePayload = {
    kind: string;
    id: number;
    outcome: string;
    date: string | null;
    overbook: boolean;
};

/** The row's key, as in its error field `stay_choices.{key}`. */
export function stayEffectKey(effect: Effect): string {
    return `${effect.kind}_${effect.id}`;
}

/** The row as the system suggests it. */
function suggested(effect: Effect): StayChoice {
    return {
        outcome:
            effect.outcome === 'move'
                ? 'move'
                : effect.outcome === 'keep'
                  ? 'keep'
                  : 'drop',
        date: effect.to ?? effect.date,
        overbook: false,
    };
}

/**
 * The `stay_choices` the form sends: only the rows staff changed from the suggestion, or chose to overbook.
 */
export function stayChoicesPayload(
    effects: Effect[],
    choices: Record<string, StayChoice>,
): StayChoicePayload[] {
    return effects.flatMap((effect) => {
        const choice = choices[stayEffectKey(effect)];

        if (!effect.editable || choice === undefined) {
            return [];
        }

        const suggestion = suggested(effect);
        const same =
            choice.outcome === suggestion.outcome &&
            (choice.outcome !== 'move' || choice.date === suggestion.date) &&
            !choice.overbook;

        if (same) {
            return [];
        }

        const drop = effect.kind === 'activity' ? 'cancel' : 'remove';

        return [
            {
                kind: effect.kind,
                id: effect.id,
                outcome: choice.outcome === 'drop' ? drop : choice.outcome,
                date: choice.outcome === 'move' ? choice.date : null,
                overbook: effect.kind === 'activity' && choice.overbook,
            },
        ];
    });
}

type Props = {
    effects: Effect[];
    /** Staff choices by row key. A row without one shows the suggestion. */
    choices: Record<string, StayChoice>;
    onChoiceChange: (key: string, choice: StayChoice) => void;
    /** The form errors, for `stay_choices` and `stay_choices.{key}`. */
    errors: Record<string, string | undefined>;
};

/**
 * What a date change does to the stay's activity bookings and dated add-ons, from the Change dates preview
 * (`stayEffects`). Each editable row starts on the system's suggestion and lets staff move it to another date, keep it
 * on its date, or cancel (an activity) or remove (an add-on) it. An activity moved to a full date is refused when
 * saved: the row then offers Overbook. A row already on the folio, and an activity row for a user who may not book
 * activities, is text only. Shows nothing when nothing changes. Used by Change dates on the reservation page and by
 * the Stay View dates dialog. See docs/18-front-desk/01-check-in-and-check-out.md.
 */
export function StayEffectsList({
    effects,
    choices,
    onChoiceChange,
    errors,
}: Props) {
    if (effects.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2 text-sm">
            <span className="font-medium">Activities and add-ons</span>
            <ul className="flex flex-col gap-2">
                {effects.map((effect) => {
                    const key = stayEffectKey(effect);

                    return (
                        <li key={key}>
                            {effect.editable ? (
                                <StayEffectRow
                                    effect={effect}
                                    choice={choices[key] ?? suggested(effect)}
                                    onChange={(choice) =>
                                        onChoiceChange(key, choice)
                                    }
                                    error={errors[`stay_choices.${key}`]}
                                />
                            ) : (
                                <span className="text-muted-foreground">
                                    {effect.line}
                                </span>
                            )}
                        </li>
                    );
                })}
            </ul>
            {errors.stay_choices && (
                <p className="text-sm text-destructive">
                    {errors.stay_choices}
                </p>
            )}
        </div>
    );
}

function StayEffectRow({
    effect,
    choice,
    onChange,
    error,
}: {
    effect: Effect;
    choice: StayChoice;
    onChange: (choice: StayChoice) => void;
    error: string | undefined;
}) {
    const isActivity = effect.kind === 'activity';
    const items = [
        { value: 'move', label: 'Move to' },
        { value: 'keep', label: `Keep on ${formatDate(effect.date)}` },
        { value: 'drop', label: isActivity ? 'Cancel' : 'Remove' },
    ];

    return (
        <div className="flex flex-col gap-1">
            <div className="flex flex-wrap items-center gap-2">
                <span className="min-w-0 flex-1 truncate" title={effect.line}>
                    {effect.label}
                </span>
                <Select
                    items={items}
                    value={choice.outcome}
                    onValueChange={(next) =>
                        onChange({
                            ...choice,
                            outcome: (next ?? 'keep') as StayChoiceOutcome,
                        })
                    }
                >
                    <SelectTrigger
                        size="sm"
                        className="w-36"
                        aria-label={`What happens to ${effect.label}`}
                        aria-invalid={!!error}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent alignItemWithTrigger={false}>
                        <SelectGroup>
                            {items.map((item) => (
                                <SelectItem key={item.value} value={item.value}>
                                    {item.label}
                                </SelectItem>
                            ))}
                        </SelectGroup>
                    </SelectContent>
                </Select>
                {choice.outcome === 'move' && (
                    <DatePicker
                        id={`stay-choice-${stayEffectKey(effect)}`}
                        value={choice.date}
                        onChange={(date) =>
                            onChange({ ...choice, date: date || choice.date })
                        }
                        min={effect.earliest ?? undefined}
                        max={effect.latest ?? undefined}
                        openOn={choice.date}
                        className="w-36"
                        aria-invalid={!!error}
                    />
                )}
            </div>
            {error && <p className="text-sm text-destructive">{error}</p>}
            {isActivity &&
                choice.outcome === 'move' &&
                (choice.overbook || error) && (
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={choice.overbook}
                            onCheckedChange={(checked) =>
                                onChange({ ...choice, overbook: checked })
                            }
                        />
                        Overbook: book it on this date anyway
                    </label>
                )}
        </div>
    );
}
