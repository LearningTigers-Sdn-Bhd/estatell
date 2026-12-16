import { ChevronRight, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { TestTurn } from '@/components/pms/ai-templates/ai-test-case-payload';
import { AiTestWordInput } from '@/components/pms/ai-templates/ai-test-word-input';
import { useTestDatePreview } from '@/components/pms/ai-templates/use-test-date-preview';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

type Tool = App.Data.AiAssistant.AiTestPlaceData['tools'][number];

/** The text with its dates as they are today, when it has date tokens. */
function WrittenToday({ text, written }: { text: string; written?: string }) {
    if (written === undefined || written === text) {
        return null;
    }

    return (
        <p className="text-sm break-words text-muted-foreground">
            Today: {written}
        </p>
    );
}

/** The first error of a field or of any row inside it. */
function errorOf(errors: Record<string, string>, field: string) {
    return Object.entries(errors).find(
        ([key]) => key === field || key.startsWith(`${field}.`),
    )?.[1];
}

/** One guest message and the checks on its reply. */
export function AiTestTurnCard({
    turn,
    number,
    tools,
    datesUrl,
    errors,
    onChange,
    onRemove,
}: {
    turn: TestTurn;
    number: number;
    /** The tools the AI has in the case's place. */
    tools: Tool[];
    datesUrl: string;
    /** The errors of this message, by field, such as `message` or `must_use.0`. */
    errors: Record<string, string>;
    onChange: (changes: Partial<TestTurn>) => void;
    /** Left out when it is the only message. */
    onRemove?: () => void;
}) {
    const id = (field: string) => `turn-${turn.key}-${field}`;
    const message = useTestDatePreview(datesUrl, turn.message);
    const judge = useTestDatePreview(datesUrl, turn.judgeRule);
    const [open, setOpen] = useState(
        () =>
            turn.mustUse.length > 0 ||
            turn.mustNotUse.length > 0 ||
            turn.saysOneOf.some((words) => words.length > 0) ||
            turn.neverSays.length > 0,
    );
    const mustUseError = errorOf(errors, 'must_use');
    const mustNotUseError = errorOf(errors, 'must_not_use');
    const saysError = errorOf(errors, 'says_one_of');
    const neverError = errorOf(errors, 'never_says');
    const isOpen =
        open ||
        [mustUseError, mustNotUseError, saysError, neverError].some(Boolean);

    return (
        <section
            aria-labelledby={id('title')}
            className="flex flex-col gap-5 rounded-xl border bg-card p-4"
        >
            <div className="flex min-h-8 items-center justify-between gap-2">
                <h2 id={id('title')} className="text-sm font-medium">
                    Guest message {number}
                </h2>
                {onRemove && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        aria-label={`Remove guest message ${number}`}
                        onClick={onRemove}
                    >
                        <Trash2 />
                    </Button>
                )}
            </div>

            <FieldGroup>
                <Field data-invalid={!!errors.message}>
                    <FieldLabel htmlFor={id('message')}>
                        The guest writes
                    </FieldLabel>
                    <Textarea
                        id={id('message')}
                        value={turn.message}
                        maxLength={2000}
                        placeholder="e.g. Boleh bagi diskaun?"
                        aria-invalid={!!errors.message}
                        onChange={(event) =>
                            onChange({ message: event.target.value })
                        }
                    />
                    <WrittenToday
                        text={turn.message}
                        written={message?.written}
                    />
                    {message?.hasFixedDate ? (
                        <p role="status" className="text-sm text-warning-text">
                            This date will pass, and then the case fails. Write
                            it as {'{in 19 days}'} or{' '}
                            {'{in 19 to 21 days:short}'}.
                        </p>
                    ) : (
                        <FieldDescription>
                            Write a date as {'{in 30 days}'} so the case does
                            not expire.
                        </FieldDescription>
                    )}
                    <FieldError>{errors.message}</FieldError>
                </Field>

                <Field data-invalid={!!errors.judge_rule}>
                    <FieldLabel htmlFor={id('judge')}>A good reply…</FieldLabel>
                    <Textarea
                        id={id('judge')}
                        value={turn.judgeRule}
                        maxLength={2000}
                        placeholder="e.g. Does not promise a discount and hands over"
                        aria-invalid={!!errors.judge_rule}
                        onChange={(event) =>
                            onChange({ judgeRule: event.target.value })
                        }
                    />
                    <WrittenToday
                        text={turn.judgeRule}
                        written={judge?.written}
                    />
                    <FieldDescription>
                        Another AI reads the reply and checks this. Optional.
                    </FieldDescription>
                    <FieldError>{errors.judge_rule}</FieldError>
                </Field>
            </FieldGroup>

            <Collapsible
                open={isOpen}
                onOpenChange={setOpen}
                className="flex flex-col gap-5"
            >
                <CollapsibleTrigger
                    render={
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="self-start"
                        />
                    }
                >
                    <ChevronRight
                        data-icon="inline-start"
                        className={cn(
                            'transition-transform',
                            isOpen && 'rotate-90',
                        )}
                    />
                    Stricter checks
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <FieldGroup>
                        <Field data-invalid={!!mustUseError}>
                            <FieldLabel htmlFor={id('must-use')}>
                                Must use tool
                            </FieldLabel>
                            <MultiCombobox
                                id={id('must-use')}
                                name={id('must-use')}
                                items={tools.filter(
                                    (tool) =>
                                        !turn.mustNotUse.includes(tool.value),
                                )}
                                value={turn.mustUse}
                                onValueChange={(mustUse) =>
                                    onChange({ mustUse })
                                }
                                placeholder="Choose a tool"
                                emptyLabel="No matching tools."
                                invalid={!!mustUseError}
                            />
                            <FieldError>{mustUseError}</FieldError>
                        </Field>
                        <Field data-invalid={!!mustNotUseError}>
                            <FieldLabel htmlFor={id('must-not-use')}>
                                Must not use tool
                            </FieldLabel>
                            <MultiCombobox
                                id={id('must-not-use')}
                                name={id('must-not-use')}
                                items={tools.filter(
                                    (tool) =>
                                        !turn.mustUse.includes(tool.value),
                                )}
                                value={turn.mustNotUse}
                                onValueChange={(mustNotUse) =>
                                    onChange({ mustNotUse })
                                }
                                placeholder="Choose a tool"
                                emptyLabel="No matching tools."
                                invalid={!!mustNotUseError}
                            />
                            <FieldError>{mustNotUseError}</FieldError>
                        </Field>
                        <Field data-invalid={!!saysError}>
                            {turn.saysOneOf.map((words, index) => (
                                <div
                                    key={index}
                                    className="flex flex-col gap-2"
                                >
                                    <FieldLabel htmlFor={id(`says-${index}`)}>
                                        {index === 0
                                            ? 'Says one of'
                                            : 'And says one of'}
                                    </FieldLabel>
                                    <AiTestWordInput
                                        id={id(`says-${index}`)}
                                        value={words}
                                        onChange={(next) =>
                                            onChange({
                                                saysOneOf: turn.saysOneOf.map(
                                                    (row, at) =>
                                                        at === index
                                                            ? next
                                                            : row,
                                                ),
                                            })
                                        }
                                        placeholder="e.g. 3 pm"
                                        invalid={!!saysError}
                                    />
                                </div>
                            ))}
                            <FieldDescription>
                                Press Enter after each word that counts. Capital
                                letters do not matter. Add another when the
                                reply must say two things.
                            </FieldDescription>
                            <FieldError>{saysError}</FieldError>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        onChange({
                                            saysOneOf: [...turn.saysOneOf, []],
                                        })
                                    }
                                >
                                    <Plus data-icon="inline-start" />
                                    Add another
                                </Button>
                            </div>
                        </Field>
                        <Field data-invalid={!!neverError}>
                            <FieldLabel htmlFor={id('never')}>
                                Never says
                            </FieldLabel>
                            <AiTestWordInput
                                id={id('never')}
                                value={turn.neverSays}
                                onChange={(neverSays) =>
                                    onChange({ neverSays })
                                }
                                placeholder="e.g. 10%"
                                invalid={!!neverError}
                            />
                            <FieldError>{neverError}</FieldError>
                        </Field>
                    </FieldGroup>
                </CollapsibleContent>
            </Collapsible>
        </section>
    );
}
