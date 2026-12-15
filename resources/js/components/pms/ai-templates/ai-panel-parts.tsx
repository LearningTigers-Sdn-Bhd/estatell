import { Info } from 'lucide-react';
import { toRulePayload } from '@/components/pms/ai-templates/ai-rule-payload';
import { useRuleLinePreview } from '@/components/pms/ai-templates/use-rule-line-preview';
import { Spinner } from '@/components/ui/spinner';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

/** Shown once in every side panel: the rules are guidance, not protection. */
export function AiGuidanceNote() {
    return (
        <p className="flex gap-2 text-xs text-muted-foreground">
            <Info aria-hidden className="mt-0.5 size-3.5 shrink-0" />
            The AI follows these rules as guidance. Prices, rooms and bookings
            are always checked by Estatell.
        </p>
    );
}

/** "The AI will read": the finished line of one rule, updated while typing. Give it the rule's key as its `key`. */
export function AiLinePreview({
    rule,
    savedRule,
    previewUrl,
}: {
    rule: Rule;
    /** The same rule as saved, so the preview starts from its line. Null for a rule that is not saved. */
    savedRule: Rule | null;
    previewUrl: string;
}) {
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
                    Nothing yet. This rule's question or blocks are not filled
                    in, or not connected in a way the AI can read.
                </p>
            )}
        </div>
    );
}
