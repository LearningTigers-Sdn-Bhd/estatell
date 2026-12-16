import { Lock, MousePointerClick } from 'lucide-react';
import type { Picked } from '@/components/pms/ai-templates/ai-flow-edit';
import {
    ruleLabel,
    rulesOf,
    triggerLabels,
} from '@/components/pms/ai-templates/ai-flow-triggers';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { AiGuidanceNote } from '@/components/pms/ai-templates/ai-panel-parts';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

/** The rule a pick is about: a block's or an arrow's rule, or a trigger's picked row. */
function pickedRule(rules: Rule[], picked: Picked | null): Rule | null {
    if (picked === null) {
        return null;
    }

    if (picked.type === 'trigger') {
        return rules.find((rule) => rule.key === picked.ruleKey) ?? null;
    }

    return (
        rules.find((rule) =>
            picked.type === 'block'
                ? rule.blocks.some((block) => block.id === picked.blockId)
                : rule.arrows.some((arrow) => arrow.id === picked.arrowId),
        ) ?? null
    );
}

/**
 * The side panel of a property's AI rules tab, read only: the picked rule's source and what it means, the picked block,
 * and the line the AI reads. A picked trigger lists its rules. See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
export function AiRuleReadPanel({
    rules,
    picked,
    onPick,
}: {
    rules: Rule[];
    picked: Picked | null;
    onPick: (picked: Picked) => void;
}) {
    const rule = pickedRule(rules, picked);
    const block =
        picked?.type === 'block'
            ? rule?.blocks.find((candidate) => candidate.id === picked.blockId)
            : undefined;

    return (
        <aside className="flex w-80 shrink-0 flex-col border-l">
            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4">
                {rule ? (
                    <>
                        <div className="flex flex-col gap-2">
                            <div className="flex flex-wrap items-center gap-2">
                                {rule.source && (
                                    <StatusBadge
                                        status={rule.source}
                                        icon={rule.isLocked ? Lock : undefined}
                                    />
                                )}
                            </div>
                            <h2 className="text-base font-medium break-words">
                                {ruleLabel(rule)}
                            </h2>
                            {rule.sourceDescription && (
                                <p className="text-sm text-muted-foreground">
                                    {rule.sourceDescription}
                                </p>
                            )}
                        </div>

                        {rule.trigger === 'when' && (
                            <div className="flex flex-col gap-1 text-sm">
                                <span className="font-medium">
                                    When the guest…
                                </span>
                                <p className="break-words">{rule.question}</p>
                            </div>
                        )}

                        {block && (
                            <div className="flex flex-col gap-1 text-sm">
                                <span className="flex items-center gap-1.5 text-muted-foreground">
                                    <AiKindIcon kind={block.kind} />
                                    {block.kindLabel}
                                </span>
                                <span className="font-medium break-words">
                                    {block.name}
                                </span>
                                {block.wording && (
                                    <p className="break-words">
                                        {block.wording}
                                    </p>
                                )}
                                {block.tool && (
                                    <p className="font-mono text-xs">
                                        {block.tool}
                                    </p>
                                )}
                            </div>
                        )}

                        <div className="flex flex-col gap-1 rounded-lg bg-muted p-3 text-sm">
                            <span className="font-medium">The AI reads</span>
                            {rule.line ? (
                                <p className="whitespace-pre-wrap">
                                    {rule.line}
                                </p>
                            ) : (
                                <p className="text-muted-foreground">
                                    Nothing. This rule cannot be built, so
                                    guests do not get it.
                                </p>
                            )}
                        </div>

                        <AiGuidanceNote />
                    </>
                ) : picked?.type === 'trigger' ? (
                    <div className="flex flex-col gap-2">
                        <h2 className="text-base font-medium">
                            {triggerLabels[picked.trigger]}
                        </h2>
                        {rulesOf(rules, picked.trigger).length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No rules here.
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-1">
                                {rulesOf(rules, picked.trigger).map((item) => (
                                    <li key={item.key}>
                                        <Button
                                            variant="ghost"
                                            className="h-auto w-full justify-start gap-2 py-1.5 text-left whitespace-normal"
                                            onClick={() =>
                                                onPick({
                                                    ...picked,
                                                    ruleKey: item.key,
                                                })
                                            }
                                        >
                                            {item.source && (
                                                <StatusBadge
                                                    status={item.source}
                                                    icon={
                                                        item.isLocked
                                                            ? Lock
                                                            : undefined
                                                    }
                                                />
                                            )}
                                            {ruleLabel(item)}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                ) : (
                    <p className="flex gap-2 text-sm text-muted-foreground">
                        <MousePointerClick
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0"
                        />
                        Pick a block, an arrow or a trigger to see its rule.
                        These rules are read only here.
                    </p>
                )}
            </div>
        </aside>
    );
}
