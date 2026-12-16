import { Lock, MousePointerClick, Plus, Trash2, X } from 'lucide-react';
import { AiToolIcon } from '@/components/pms/ai-templates/ai-tool-icon';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import {
    AiGuidanceNote,
    AiLinePreview,
    AiPanelHeading,
} from '@/components/pms/ai-templates/ai-panel-parts';
import { exitLabels } from '@/components/pms/ai-templates/ai-flow-blocks';
import { needToolDetails } from '@/components/pms/ai-templates/ai-flow-edit';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupText,
    InputGroupTextarea,
} from '@/components/ui/input-group';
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
    /** Errors of a refused save for this rule and block: `rule` and the block's `name`, `wording`, `tool` and `needs`. */
    errors: {
        rule?: string;
        name?: string;
        wording?: string;
        tool?: string;
        needs?: string;
    };
    onBlockChange: (changes: {
        name?: string;
        wording?: string;
        needs?: string[];
    }) => void;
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
                        <AiPanelHeading
                            kind={block.kind}
                            title={block.name || 'Untitled block'}
                            description={
                                <span className="flex items-center gap-2">
                                    {block.kindLabel}
                                    {rule.isLocked && (
                                        <Badge variant="secondary">
                                            Locked
                                        </Badge>
                                    )}
                                </span>
                            }
                        />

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
                                        A label to help you find this block. The
                                        AI and guests never see it.
                                    </FieldDescription>
                                    <FieldError>{errors.name}</FieldError>
                                </Field>

                                {block.kind === 'need' ? (
                                    <NeedField
                                        fromTool={needToolDetails(
                                            rule,
                                            block,
                                            tools,
                                        )}
                                        needs={block.needs}
                                        error={errors.needs}
                                        onChange={(needs) =>
                                            onBlockChange({ needs })
                                        }
                                    />
                                ) : block.kind === 'tool' ? (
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
                                        <InputGroup>
                                            <InputGroupTextarea
                                                id="ai-block-wording"
                                                aria-describedby="ai-block-wording-help"
                                                rows={4}
                                                maxLength={1000}
                                                placeholder={
                                                    wording.placeholder
                                                }
                                                value={block.wording ?? ''}
                                                onChange={(event) =>
                                                    onBlockChange({
                                                        wording:
                                                            event.target.value,
                                                    })
                                                }
                                                aria-invalid={!!errors.wording}
                                            />
                                            <InputGroupAddon
                                                align="block-end"
                                                className="border-t"
                                            >
                                                <InputGroupText
                                                    id="ai-block-wording-help"
                                                    className="font-normal"
                                                >
                                                    {wording.help}
                                                </InputGroupText>
                                            </InputGroupAddon>
                                        </InputGroup>
                                        <FieldError>
                                            {errors.wording}
                                        </FieldError>
                                    </Field>
                                ) : null}
                            </>
                        )}

                        <Button
                            variant="outline"
                            className="w-full text-destructive"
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
                            className="w-full text-destructive"
                            onClick={onDeleteArrow}
                        >
                            <Trash2 data-icon="inline-start" />
                            Delete arrow
                        </Button>
                    </div>
                ) : (
                    <>
                        <AiGuidanceNote />
                        <EmptyState
                            icon={MousePointerClick}
                            title="Pick a block to edit"
                            description="Or add one from the list on the left. Pick Always or When to add a rule."
                        />
                    </>
                )}
            </div>

            {rule && block && (
                <div className="border-t p-2">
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

/**
 * The details of a NEED block: the TOOL's after it, read only, then the admin's own, one per row. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#inputs.
 */
function NeedField({
    fromTool,
    needs,
    error,
    onChange,
}: {
    fromTool: { tool: Tool | null; details: string[] };
    needs: string[];
    error?: string;
    onChange: (needs: string[]) => void;
}) {
    const { tool, details } = fromTool;

    return (
        <Field data-invalid={!!error}>
            <FieldLabel
                htmlFor={needs.length > 0 ? 'ai-block-need-0' : undefined}
            >
                Before going on, ask for…
            </FieldLabel>
            {tool &&
                details.map((detail) => (
                    <div
                        key={detail}
                        className="flex flex-col gap-0.5 rounded-md border bg-muted px-3 py-2 text-sm"
                    >
                        <span>{detail}</span>
                        <span className="flex items-center gap-1 text-xs text-muted-foreground">
                            <Lock aria-hidden className="size-3" />
                            Needed by {tool.label}
                        </span>
                    </div>
                ))}
            {needs.map((need, index) => (
                <div key={index} className="flex items-center gap-2">
                    <Input
                        id={`ai-block-need-${index}`}
                        placeholder="e.g. the guest's name"
                        maxLength={1000}
                        value={need}
                        autoFocus={need === '' && index === needs.length - 1}
                        onChange={(event) =>
                            onChange(
                                needs.map((current, position) =>
                                    position === index
                                        ? event.target.value
                                        : current,
                                ),
                            )
                        }
                        aria-invalid={!!error}
                    />
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={`Remove "${need || 'empty detail'}"`}
                        onClick={() =>
                            onChange(
                                needs.filter(
                                    (_, position) => position !== index,
                                ),
                            )
                        }
                    >
                        <X />
                    </Button>
                </div>
            ))}
            <Button
                variant="outline"
                size="sm"
                className="w-full"
                onClick={() => onChange([...needs, ''])}
            >
                <Plus data-icon="inline-start" />
                Add detail
            </Button>
            <FieldDescription>
                {tool && details.length > 0
                    ? `Details marked "Needed by ${tool.label}" cannot be removed.`
                    : 'One detail per row. The AI asks for the ones the guest has not given.'}
            </FieldDescription>
            <FieldError>{error}</FieldError>
        </Field>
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
