import { MousePointerClick, Trash2 } from 'lucide-react';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { AiToolIcon } from '@/components/pms/ai-templates/ai-tool-icon';
import { EnumSelect } from '@/components/pms/enum-select';
import {
    AiGuidanceNote,
    AiLinePreview,
} from '@/components/pms/ai-templates/ai-panel-parts';
import { exitLabels } from '@/components/pms/ai-templates/ai-flow-blocks';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;
type Tool = App.Data.AiAssistant.AiToolOptionData;

/** The wording field of each kind. See docs/35-ai-assistant/08-ai-templates-admin.md#inputs. */
const wordingFields = new Map<
    string,
    { label: string; placeholder: string; help: string }
>([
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
    /** Errors of a refused save for this rule and block: `rule` and the block's `name`, `wording` and `tool`. */
    errors: { rule?: string; name?: string; wording?: string; tool?: string };
    onBlockChange: (changes: { name?: string; wording?: string }) => void;
    /** The tools a TOOL block may call. */
    tools: Tool[];
    onToolChange: (tool: string) => void;
    onDelete: () => void;
    /** The picked arrow, when an arrow is picked instead of a block. */
    arrow: { from: string; exit: string; to: string } | null;
    onDeleteArrow: () => void;
};

/**
 * The side panel of the AI template canvas: the picked block's fields or the picked arrow, and the line the AI reads, pinned at
 * the bottom. A trigger has its own panel (ai-trigger-panel.tsx). See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 */
export function AiBlockPanel({
    rule,
    block,
    savedRule,
    previewUrl,
    errors,
    onBlockChange,
    tools,
    onToolChange,
    onDelete,
    arrow,
    onDeleteArrow,
}: Props) {
    const wording = block ? wordingFields.get(block.kind) : undefined;

    return (
        <aside className="flex w-80 shrink-0 flex-col border-l">
            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4">
                {rule && block ? (
                    <>
                        <div className="flex flex-col gap-2">
                            <div className="flex items-center gap-2">
                                <span className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                    <AiKindIcon kind={block.kind} />
                                    {block.kindLabel}
                                </span>
                                {rule.isLocked && (
                                    <Badge variant="secondary">Locked</Badge>
                                )}
                            </div>
                            <h2 className="text-base font-medium break-words">
                                {block.name || 'Untitled block'}
                            </h2>
                        </div>

                        <AiGuidanceNote />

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
                                <Field data-invalid={!!errors.name}>
                                    <FieldLabel htmlFor="ai-block-name">
                                        Name on the canvas
                                    </FieldLabel>
                                    <Input
                                        id="ai-block-name"
                                        placeholder="e.g. Suggest breakfast"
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
                                        Only admins see this. The AI does not
                                        read it.
                                    </FieldDescription>
                                    <FieldError>{errors.name}</FieldError>
                                </Field>

                                {block.kind === 'tool' ? (
                                    <ToolField
                                        tools={tools}
                                        value={block.tool}
                                        error={errors.tool}
                                        onChange={onToolChange}
                                    />
                                ) : wording ? (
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
                                    <p className="text-sm text-muted-foreground">
                                        This block is edited in a later step.
                                    </p>
                                )}
                            </>
                        )}

                        <Button
                            variant="outline"
                            className="self-start text-destructive"
                            onClick={onDelete}
                        >
                            <Trash2 data-icon="inline-start" />
                            Delete block
                        </Button>
                    </>
                ) : arrow ? (
                    <div className="flex flex-col gap-3 text-sm">
                        <Badge variant="outline" className="self-start">
                            Arrow
                        </Badge>
                        <p>
                            From "{arrow.from}"
                            {exitLabels[arrow.exit] &&
                                ` (${exitLabels[arrow.exit]})`}{' '}
                            to "{arrow.to}".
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
                        <AiGuidanceNote />
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <MousePointerClick aria-hidden className="size-4" />
                            Pick a block to edit it, or add one from the list on
                            the left. Pick Always or When to add a rule.
                        </p>
                    </>
                )}
            </div>

            {rule && block && (
                <div className="border-t p-4">
                    <AiLinePreview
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

/** The tool picker of a TOOL block: each tool with its icon and what it does, then where it is and its code name. */
function ToolField({
    tools,
    value,
    error,
    onChange,
}: {
    tools: Tool[];
    value: string | null;
    error?: string;
    onChange: (tool: string) => void;
}) {
    const picked = tools.find((tool) => tool.value === value);

    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor="ai-block-tool">Use this tool</FieldLabel>
            <EnumSelect
                id="ai-block-tool"
                name="tool"
                variant="rich"
                options={tools.map((tool) => ({
                    value: tool.value,
                    label: tool.label,
                    description: tool.summary,
                    icon: <AiToolIcon tool={tool.value} />,
                }))}
                value={value ?? undefined}
                onValueChange={(next) => next && onChange(next)}
                placeholder="Choose a tool"
                placeholderIcon={<AiToolIcon tool={null} />}
                placeholderDescription="What the AI calls at this step."
                className={cn(!picked && 'border-dashed')}
                aria-invalid={!!error}
            />
            {picked && (
                <FieldDescription>
                    In {listOf(picked.places)}.{' '}
                    <span className="font-mono text-xs">{picked.value}</span>
                </FieldDescription>
            )}
            <FieldError>{error}</FieldError>
        </Field>
    );
}

/** "a", "a and b", "a, b and c". */
function listOf(items: string[]): string {
    return items.length <= 1
        ? (items[0] ?? '')
        : `${items.slice(0, -1).join(', ')} and ${items.at(-1)}`;
}
