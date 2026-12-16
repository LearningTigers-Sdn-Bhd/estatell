import { Lock, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { AiFirstBlockMenu } from '@/components/pms/ai-templates/ai-first-block-menu';
import type { AddableKind } from '@/components/pms/ai-templates/ai-flow-edit';
import {
    ruleLabel,
    rulesOf,
} from '@/components/pms/ai-templates/ai-flow-triggers';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import {
    AiGuidanceNote,
    AiLinePreview,
} from '@/components/pms/ai-templates/ai-panel-parts';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

type RowErrors = { rule?: string; question?: string };

/**
 * A rule to read: its question or first block, and its lock or source. A click picks it, which opens it for editing. A
 * From template rule on a property stays like this, as it changes only on its template.
 */
function ViewRuleRow({
    rule,
    isPicked,
    frozen,
    takesFocus,
    errors,
    onPick,
}: {
    rule: Rule;
    isPicked: boolean;
    frozen: boolean;
    /** It was just closed with Done, so the keyboard stays on it. */
    takesFocus: boolean;
    errors: RowErrors;
    onPick: () => void;
}) {
    const error = errors.question ?? errors.rule;

    return (
        <li>
            <button
                type="button"
                autoFocus={takesFocus}
                onClick={onPick}
                className={cn(
                    'flex w-full flex-col items-start gap-2 p-3 text-left text-sm outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                    isPicked && 'bg-muted',
                )}
            >
                <span className="flex w-full items-start justify-between gap-2">
                    <span className="min-w-0 font-medium break-words">
                        {ruleLabel(rule)}
                    </span>
                    {!frozen && (
                        <span className="flex shrink-0 items-center gap-1.5 pt-0.5 text-muted-foreground">
                            {rule.isLocked && (
                                <Lock
                                    aria-label="Locked rule"
                                    className="size-3.5"
                                />
                            )}
                            <Pencil aria-hidden className="size-3.5" />
                        </span>
                    )}
                </span>
                {frozen && rule.source && (
                    <StatusBadge
                        status={rule.source}
                        icon={rule.isLocked ? Lock : undefined}
                    />
                )}
                {error && <span className="text-destructive">{error}</span>}
            </button>
        </li>
    );
}

/** The picked rule, open for editing until Done or until another rule is picked. */
function EditRuleRow({
    rule,
    canLock,
    errors,
    onChange,
    onDelete,
    onDone,
}: {
    rule: Rule;
    canLock: boolean;
    errors: RowErrors;
    onChange: (changes: { question?: string; isLocked?: boolean }) => void;
    onDelete: () => void;
    onDone: () => void;
}) {
    const row = useRef<HTMLLIElement>(null);
    const question = useRef<HTMLTextAreaElement>(null);
    const label = ruleLabel(rule);
    const questionId = `ai-rule-question-${rule.key}`;
    const lockId = `ai-rule-lock-${rule.key}`;

    // Opened from the list, the canvas, a publish problem or "Add question": show it, with the cursor in its question.
    useEffect(() => {
        row.current?.scrollIntoView({ block: 'nearest' });
        (question.current ?? row.current)?.focus();
    }, []);

    return (
        <li
            ref={row}
            tabIndex={-1}
            className="flex flex-col gap-2 p-3 outline-none"
        >
            {rule.trigger === 'when' ? (
                <Field data-invalid={!!errors.question}>
                    <FieldLabel htmlFor={questionId} className="sr-only">
                        When the guest…
                    </FieldLabel>
                    <Textarea
                        ref={question}
                        id={questionId}
                        rows={2}
                        maxLength={1000}
                        placeholder="e.g. asks about a wedding or an event"
                        value={rule.question ?? ''}
                        onChange={(event) =>
                            onChange({ question: event.target.value })
                        }
                        aria-invalid={!!errors.question}
                    />
                    <FieldError>{errors.question}</FieldError>
                </Field>
            ) : (
                <span className="text-sm font-medium break-words">{label}</span>
            )}

            {errors.rule && (
                <p className="text-sm text-destructive">{errors.rule}</p>
            )}

            <div className="flex items-center justify-end gap-1">
                {canLock && (
                    <Field orientation="horizontal" className="w-auto flex-1">
                        <Checkbox
                            id={lockId}
                            checked={rule.isLocked}
                            onCheckedChange={(checked) =>
                                onChange({ isLocked: checked === true })
                            }
                        />
                        <FieldLabel htmlFor={lockId}>Lock</FieldLabel>
                    </Field>
                )}
                <Button
                    variant="ghost"
                    size="icon-sm"
                    className="text-destructive"
                    aria-label={`Delete the rule "${label}"`}
                    onClick={onDelete}
                >
                    <Trash2 />
                </Button>
                <Button variant="outline" size="sm" onClick={onDone}>
                    Done
                </Button>
            </div>
        </li>
    );
}

/**
 * The side panel of a trigger: its rules in prompt order as one list, with the picked one open for editing, and
 * the line of the picked rule. See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 */
export function AiTriggerPanel({
    trigger,
    rules,
    savedRules,
    pickedRuleKey,
    previewUrl,
    isFrozen = () => false,
    canLock = true,
    errorsFor,
    onPickRule,
    onAdd,
    onChange,
    onDelete,
}: {
    trigger: Trigger;
    rules: Rule[];
    savedRules: Rule[];
    pickedRuleKey: string | null;
    previewUrl: string;
    /** A frozen rule (From template on a property) is listed but changes only on its template. */
    isFrozen?: (rule: Rule) => boolean;
    /** Whether a rule can be locked. A lock means something only on a template. */
    canLock?: boolean;
    /** Errors of a refused save for one rule. */
    errorsFor: (rule: Rule) => RowErrors;
    /** Opens a rule, or closes the open one with null. */
    onPickRule: (key: string | null) => void;
    /** A new rule with this first block, or a new question, which starts without one. */
    onAdd: (kind: AddableKind | null) => void;
    onChange: (
        key: string,
        changes: { question?: string; isLocked?: boolean },
    ) => void;
    onDelete: (rule: Rule) => void;
}) {
    const rows = rulesOf(rules, trigger);
    const pickedRule = rows.find((rule) => rule.key === pickedRuleKey);
    const [doneKey, setDoneKey] = useState<string | null>(null);

    return (
        <aside className="flex w-80 shrink-0 flex-col border-l">
            <div className="relative flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4">
                <div className="flex flex-col gap-2">
                    <h2 className="flex items-center gap-2 text-base font-medium">
                        <AiKindIcon kind={trigger} />
                        {trigger === 'always' ? 'Always' : 'When the guest…'}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {trigger === 'always'
                            ? 'Rules here apply to every reply.'
                            : 'Write what the guest wants, not their exact words.'}
                    </p>
                </div>

                <AiGuidanceNote />

                {rows.length > 0 && (
                    <>
                        <p className="text-xs text-muted-foreground">
                            {canLock
                                ? 'Properties use a locked rule as it is and cannot change it.'
                                : 'From template rules change only on the template.'}
                        </p>
                        {/* `shrink-0`: a clipped list would shrink to fit, and the panel would not scroll. */}
                        <ol className="flex shrink-0 flex-col divide-y overflow-hidden rounded-lg border">
                            {rows.map((rule) =>
                                rule.key === pickedRuleKey &&
                                !isFrozen(rule) ? (
                                    <EditRuleRow
                                        key={rule.key}
                                        rule={rule}
                                        canLock={canLock}
                                        errors={errorsFor(rule)}
                                        onChange={(changes) =>
                                            onChange(rule.key, changes)
                                        }
                                        onDelete={() => onDelete(rule)}
                                        onDone={() => {
                                            setDoneKey(rule.key);
                                            onPickRule(null);
                                        }}
                                    />
                                ) : (
                                    <ViewRuleRow
                                        key={rule.key}
                                        rule={rule}
                                        isPicked={rule.key === pickedRuleKey}
                                        frozen={isFrozen(rule)}
                                        takesFocus={rule.key === doneKey}
                                        errors={errorsFor(rule)}
                                        onPick={() => onPickRule(rule.key)}
                                    />
                                ),
                            )}
                        </ol>
                    </>
                )}

                {trigger === 'always' ? (
                    <AiFirstBlockMenu
                        trigger={
                            <Button variant="outline" className="self-start">
                                <Plus data-icon="inline-start" />
                                Add rule
                            </Button>
                        }
                        onPick={onAdd}
                    />
                ) : (
                    <Button
                        variant="outline"
                        className="self-start"
                        onClick={() => onAdd(null)}
                    >
                        <Plus data-icon="inline-start" />
                        Add question
                    </Button>
                )}
            </div>

            {pickedRule && isFrozen(pickedRule) && (
                <div className="border-t p-4">
                    <div className="flex flex-col gap-1 rounded-lg bg-muted p-3 text-sm">
                        <span className="font-medium">The AI reads</span>
                        <p className="whitespace-pre-wrap">
                            {pickedRule.line ??
                                'Nothing. This rule cannot be built.'}
                        </p>
                    </div>
                </div>
            )}

            {pickedRule && !isFrozen(pickedRule) && (
                <div className="border-t p-4">
                    <AiLinePreview
                        key={pickedRule.key}
                        rule={pickedRule}
                        savedRule={
                            savedRules.find(
                                (rule) => rule.key === pickedRule.key,
                            ) ?? null
                        }
                        previewUrl={previewUrl}
                    />
                </div>
            )}
        </aside>
    );
}
