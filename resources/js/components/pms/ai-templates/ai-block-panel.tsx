import { Info, Lock, MousePointerClick } from 'lucide-react';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;

/** The label of each block's wording, as on its form. See docs/35-ai-assistant/08-ai-templates-admin.md#inputs. */
const wordingLabels = new Map<string, string>([
    ['always', 'In every reply, the AI must…'],
    ['when', 'When the guest…'],
    ['if', 'Only if…'],
    ['then', 'The AI should…'],
]);

/**
 * The side panel of the AI template canvas: the picked block's fields and the line the AI reads. Read only for now.
 */
export function AiBlockPanel({
    rule,
    block,
}: {
    rule: Rule | null;
    block: Block | null;
}) {
    return (
        <aside className="flex w-80 shrink-0 flex-col gap-4 overflow-y-auto border-l p-4">
            <p className="flex gap-2 text-xs text-muted-foreground">
                <Info aria-hidden className="mt-0.5 size-3.5 shrink-0" />
                The AI follows these rules as guidance. Prices, rooms and
                bookings are always checked by Estatell.
            </p>

            {rule && block ? (
                <>
                    <div className="flex flex-col gap-1">
                        <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            {block.kindLabel}
                        </span>
                        {rule.isLocked && (
                            <span className="flex items-center gap-1.5 text-sm">
                                <Lock aria-hidden className="size-3.5" />
                                Locked: properties use this rule as it is.
                            </span>
                        )}
                    </div>

                    <dl className="flex flex-col gap-3 text-sm">
                        <div className="flex flex-col gap-1">
                            <dt className="text-muted-foreground">
                                Name on the canvas
                            </dt>
                            <dd>{block.name}</dd>
                        </div>
                        {block.kind === 'merge' ? (
                            <p className="text-muted-foreground">
                                Joins arrows. The AI does not read this block.
                            </p>
                        ) : (
                            wordingLabels.has(block.kind) && (
                                <div className="flex flex-col gap-1">
                                    <dt className="text-muted-foreground">
                                        {wordingLabels.get(block.kind)}
                                    </dt>
                                    <dd className="whitespace-pre-wrap">
                                        {block.wording ?? '—'}
                                    </dd>
                                </div>
                            )
                        )}
                    </dl>

                    <div className="flex flex-col gap-1 rounded-lg bg-muted p-3 text-sm">
                        <span className="font-medium">The AI will read</span>
                        {rule.line ? (
                            <p className="whitespace-pre-wrap">{rule.line}</p>
                        ) : (
                            <p className="text-muted-foreground">
                                Nothing yet. This rule's blocks are not
                                connected in a way the AI can read.
                            </p>
                        )}
                    </div>
                </>
            ) : (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <MousePointerClick aria-hidden className="size-4" />
                    Pick a block to edit it.
                </p>
            )}
        </aside>
    );
}
