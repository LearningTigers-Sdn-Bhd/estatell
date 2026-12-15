import { Info, MousePointerClick, Trash2 } from 'lucide-react';
import { toRulePayload } from '@/components/pms/ai-templates/ai-rule-payload';
import { useRuleLinePreview } from '@/components/pms/ai-templates/use-rule-line-preview';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;

/** The wording field of each kind. See docs/35-ai-assistant/08-ai-templates-admin.md#inputs. */
const wordingFields = new Map<
    string,
    { label: string; placeholder: string; help: string }
>([
    [
        'when',
        {
            label: 'When the guest…',
            placeholder: 'e.g. asks about a wedding or an event',
            help: 'Write what the guest wants, not their exact words.',
        },
    ],
    [
        'if',
        {
            label: 'Only if…',
            placeholder: 'e.g. the stay is 3 nights or more',
            help: 'Else is optional. Leave it empty to do nothing.',
        },
    ],
    [
        'step',
        {
            label: 'The AI should…',
            placeholder:
                'e.g. suggest the breakfast plan once, in a short line',
            help: 'One instruction per block.',
        },
    ],
]);

type Props = {
    rule: Rule | null;
    block: Block | null;
    /** The same rule as saved, so the preview starts from its line. Null for a rule that is not saved. */
    savedRule: Rule | null;
    previewUrl: string;
    /** Errors of a refused save for this rule and block: `rule` and the block's `name` and `wording`. */
    errors: { rule?: string; name?: string; wording?: string };
    onBlockChange: (changes: { name?: string; wording?: string }) => void;
    onLockChange: (isLocked: boolean) => void;
    /** Deletes the picked block, or its whole rule when the block starts it (after a confirm). */
    onDelete: () => void;
    /** The picked arrow, when an arrow is picked instead of a block. */
    arrow: { from: string; exit: string; to: string } | null;
    onDeleteArrow: () => void;
};

function LinePreview({
    rule,
    savedRule,
    previewUrl,
}: Pick<Props, 'savedRule' | 'previewUrl'> & { rule: Rule }) {
    const { line, updating } = useRuleLinePreview(
        previewUrl,
        toRulePayload(rule),
        savedRule && { rule: toRulePayload(savedRule), line: savedRule.line },
    );

    return (
        <div className="flex flex-col gap-1 rounded-lg bg-muted p-3 text-sm">
            <span className="flex items-center gap-2 font-medium">
                The AI will read
                {updating && <Spinner className="size-3.5" />}
            </span>
            {line ? (
                <p className="whitespace-pre-wrap">{line}</p>
            ) : (
                <p className="text-muted-foreground">
                    Nothing yet. This rule's blocks are not filled in or
                    connected in a way the AI can read.
                </p>
            )}
        </div>
    );
}

/**
 * The side panel of the AI template canvas: the picked block's fields, the lock of its rule, and the line the AI reads,
 * pinned at the bottom. See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 */
export function AiBlockPanel({
    rule,
    block,
    savedRule,
    previewUrl,
    errors,
    onBlockChange,
    onLockChange,
    onDelete,
    arrow,
    onDeleteArrow,
}: Props) {
    const wording = block ? wordingFields.get(block.kind) : undefined;
    const startsRule = block?.kind === 'always' || block?.kind === 'when';
    const showsName = block?.kind !== 'merge' && !startsRule;

    return (
        <aside className="flex w-80 shrink-0 flex-col border-l">
            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4">
                {rule && block ? (
                    <>
                        <div className="flex flex-col gap-2">
                            <div className="flex items-center gap-2">
                                <Badge variant="outline">
                                    {block.kindLabel}
                                </Badge>
                                {rule.isLocked && (
                                    <Badge variant="secondary">Locked</Badge>
                                )}
                            </div>
                            <h2 className="text-base font-medium break-words">
                                {block.name || 'Untitled block'}
                            </h2>
                        </div>

                        <p className="flex gap-2 text-xs text-muted-foreground">
                            <Info
                                aria-hidden
                                className="mt-0.5 size-3.5 shrink-0"
                            />
                            The AI follows these rules as guidance. Prices,
                            rooms and bookings are always checked by Estatell.
                        </p>

                        {errors.rule && (
                            <p className="text-sm text-destructive">
                                {errors.rule}
                            </p>
                        )}

                        {block.kind === 'merge' ? (
                            <p className="text-sm text-muted-foreground">
                                Joins arrows. The AI does not read this block.
                            </p>
                        ) : (
                            <>
                                {block.kind === 'always' && (
                                    <p className="text-sm text-muted-foreground">
                                        Applies to every reply. Write what the
                                        AI must do in the blocks after it.
                                    </p>
                                )}

                                {showsName && (
                                    <Field data-invalid={!!errors.name}>
                                        <FieldLabel htmlFor="ai-block-name">
                                            Name on the canvas
                                        </FieldLabel>
                                        <Input
                                            id="ai-block-name"
                                            placeholder="e.g. Asks about weddings"
                                            maxLength={100}
                                            value={block.name}
                                            onChange={(event) =>
                                                onBlockChange({
                                                    name: event.target.value,
                                                })
                                            }
                                            aria-invalid={!!errors.name}
                                        />
                                        <FieldDescription>
                                            Only admins see this. The AI does
                                            not read it.
                                        </FieldDescription>
                                        <FieldError>{errors.name}</FieldError>
                                    </Field>
                                )}

                                {wording ? (
                                    <Field data-invalid={!!errors.wording}>
                                        <FieldLabel htmlFor="ai-block-wording">
                                            {wording.label}
                                        </FieldLabel>
                                        <Textarea
                                            id="ai-block-wording"
                                            rows={4}
                                            maxLength={1000}
                                            placeholder={wording.placeholder}
                                            value={block.wording ?? ''}
                                            onChange={(event) =>
                                                onBlockChange({
                                                    wording: event.target.value,
                                                })
                                            }
                                            aria-invalid={!!errors.wording}
                                        />
                                        <FieldDescription>
                                            {wording.help}
                                        </FieldDescription>
                                        <FieldError>
                                            {errors.wording}
                                        </FieldError>
                                    </Field>
                                ) : (
                                    !startsRule && (
                                        <p className="text-sm text-muted-foreground">
                                            This block is edited in a later
                                            step.
                                        </p>
                                    )
                                )}

                                {startsRule && (
                                    <Field orientation="horizontal">
                                        <Checkbox
                                            id="ai-rule-locked"
                                            checked={rule.isLocked}
                                            onCheckedChange={(checked) =>
                                                onLockChange(checked === true)
                                            }
                                        />
                                        <FieldContent>
                                            <FieldLabel htmlFor="ai-rule-locked">
                                                Lock this rule
                                            </FieldLabel>
                                            <FieldDescription>
                                                Properties use this rule as it
                                                is and cannot change it.
                                            </FieldDescription>
                                        </FieldContent>
                                    </Field>
                                )}
                            </>
                        )}

                        <Button
                            variant="outline"
                            className="self-start text-destructive"
                            onClick={onDelete}
                        >
                            <Trash2 data-icon="inline-start" />
                            {startsRule ? 'Delete rule' : 'Delete block'}
                        </Button>
                    </>
                ) : arrow ? (
                    <div className="flex flex-col gap-3 text-sm">
                        <Badge variant="outline" className="self-start">
                            Arrow
                        </Badge>
                        <p>
                            From "{arrow.from}"
                            {arrow.exit !== 'next' && ` (${arrow.exit})`} to "
                            {arrow.to}".
                        </p>
                        <Button
                            variant="outline"
                            className="self-start text-destructive"
                            onClick={onDeleteArrow}
                        >
                            <Trash2 data-icon="inline-start" />
                            Delete arrow
                        </Button>
                    </div>
                ) : (
                    <>
                        <p className="flex gap-2 text-xs text-muted-foreground">
                            <Info
                                aria-hidden
                                className="mt-0.5 size-3.5 shrink-0"
                            />
                            The AI follows these rules as guidance. Prices,
                            rooms and bookings are always checked by Estatell.
                        </p>
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <MousePointerClick aria-hidden className="size-4" />
                            Pick a block to edit it, or add one from the list on
                            the left.
                        </p>
                    </>
                )}
            </div>

            {rule && block && (
                <div className="border-t p-4">
                    <LinePreview
                        key={rule.key}
                        rule={rule}
                        savedRule={savedRule}
                        previewUrl={previewUrl}
                    />
                </div>
            )}
        </aside>
    );
}
