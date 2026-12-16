import { Info, Sparkles } from 'lucide-react';
import type { ReactNode } from 'react';
import { kindIcons } from '@/components/pms/ai-templates/ai-kind-icon';
import { toRulePayload } from '@/components/pms/ai-templates/ai-rule-payload';
import { useRuleLinePreview } from '@/components/pms/ai-templates/use-rule-line-preview';
import { PanelHeading } from '@/components/pms/panel-heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

/** The top of a side panel: the icon of a trigger or block kind, the name and a line under it. */
export function AiPanelHeading({
    kind,
    title,
    description,
}: {
    kind: string;
    title: string;
    description?: ReactNode;
}) {
    const found = kindIcons.get(kind);

    if (!found) {
        return null;
    }

    return (
        // The side panels have a full padding, so the heading's own inset goes and it lines up with the fields.
        <div className="-ms-2 -mt-2">
            <PanelHeading
                icon={found.icon}
                iconClassName={found.color}
                title={<span className="min-w-0 wrap-anywhere">{title}</span>}
                description={description}
            />
        </div>
    );
}

/**
 * Shown once in every side panel: the rules are guidance, not protection. A `note`, so a screen reader does not announce
 * it each time a panel opens.
 */
export function AiGuidanceNote() {
    return (
        <Alert role="note">
            <Info aria-hidden />
            <AlertDescription className="md:text-balance">
                The AI follows these rules as guidance. Prices, rooms and
                bookings are always checked by Estatell.
            </AlertDescription>
        </Alert>
    );
}

/** The line of one rule as the AI gets it, or why there is none. */
export function AiLineNote({
    title,
    line,
    empty,
}: {
    title: ReactNode;
    line: string | null;
    empty: string;
}) {
    return (
        <Alert role="note">
            <Sparkles aria-hidden />
            <AlertTitle className="flex items-center gap-2">{title}</AlertTitle>
            <AlertDescription
                className={cn(
                    'md:text-balance',
                    line && 'whitespace-pre-wrap text-foreground',
                )}
            >
                {line || empty}
            </AlertDescription>
        </Alert>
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
        <AiLineNote
            title={
                <>
                    The AI will read
                    {updating && <Spinner className="size-3.5" />}
                </>
            }
            line={line}
            empty="Nothing yet. This rule's question or blocks are not filled in, or not connected in a way the AI can read."
        />
    );
}
