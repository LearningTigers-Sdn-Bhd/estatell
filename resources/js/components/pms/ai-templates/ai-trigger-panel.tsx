import { Lock, Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef } from 'react';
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

type RowProps = {
    rule: Rule;
    isPicked: boolean;
    canLock: boolean;
    errors: RowErrors;
    onPick: () => void;
    onChange: (changes: { question?: string; isLocked?: boolean }) => void;
    onDelete: () => void;
};

/** A From template rule on a property: its text and source, with nothing to change. */
function FrozenRuleRow({
    rule,
    isPicked,
    onPick,
}: {
    rule: Rule;
    isPicked: boolean;
    onPick: () => void;
}) {
    return (
        <li>
            <button
                type="button"
                onClick={onPick}
                className={cn(
                    'flex w-full flex-col items-start gap-2 rounded-lg border bg-muted p-3 text-left',
                    isPicked && 'ring-2 ring-ring',
                )}
            >
                <span className="text-sm font-medium break-words">
                    {ruleLabel(rule)}
                </span>
                {rule.source && (
                    <StatusBadge
                        status={rule.source}
                        icon={rule.isLocked ? Lock : undefined}
                    />
                )}
            </button>
        </li>
    );
}

function TriggerRuleRow({
    rule,
    isPicked,
    canLock,
    errors,
    onPick,
    onChange,
    onDelete,
}: RowProps) {
    const row = useRef<HTMLLIElement>(null);
    const question = useRef<HTMLTextAreaElement>(null);
    const label = ruleLabel(rule);
    const questionId = `ai-rule-question-${rule.key}`;
    const lockId = `ai-rule-lock-${rule.key}`;

    // Picked from the canvas, a publish problem or "Add question": show the row and put the cursor in its question.
    useEffect(() => {
        if (isPicked && !row.current?.contains(document.activeElement)) {
            row.current?.scrollIntoView({ block: 'nearest' });
            question.current?.focus();
        }
    }, [isPicked]);

    return (
        <li
            ref={row}
            onFocus={onPick}
            onClick={onPick}
            className={cn(
                'flex flex-col gap-2 rounded-lg border p-3',
                isPicked && 'ring-2 ring-ring',
            )}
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
            </div>
        </li>
    );
}

/**
 * The side panel of a trigger: its rules in prompt order, each with its question (on WHEN), lock and delete, and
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
    onPickRule: (key: string) => void;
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
                        <ol className="flex flex-col gap-2">
                            {rows.map((rule) =>
                                isFrozen(rule) ? (
                                    <FrozenRuleRow
                                        key={rule.key}
                                        rule={rule}
                                        isPicked={rule.key === pickedRuleKey}
                                        onPick={() => onPickRule(rule.key)}
                                    />
                                ) : (
                                    <TriggerRuleRow
                                        key={rule.key}
                                        rule={rule}
                                        isPicked={rule.key === pickedRuleKey}
                                        canLock={canLock}
                                        errors={errorsFor(rule)}
                                        onPick={() => onPickRule(rule.key)}
                                        onChange={(changes) =>
                                            onChange(rule.key, changes)
                                        }
                                        onDelete={() => onDelete(rule)}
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
