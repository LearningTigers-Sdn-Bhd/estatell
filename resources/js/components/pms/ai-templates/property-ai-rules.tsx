import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import { AiFlowCanvas } from '@/components/pms/ai-templates/ai-flow-canvas';
import type { Picked } from '@/components/pms/ai-templates/ai-flow-edit';
import { AiRuleReadPanel } from '@/components/pms/ai-templates/ai-rule-read-panel';
import { EmptyState } from '@/components/pms/empty-state';

type AiRules = App.Data.AiAssistant.PropertyAiRulesData;

/** "Based on Default v1. Sand Bay v1 is live." */
function versionLine(aiRules: AiRules, propertyName: string): string {
    const live = `${propertyName} v${aiRules.liveNumber} is live.`;

    return aiRules.templateName === null
        ? live
        : `Based on ${aiRules.templateName} v${aiRules.templateNumber}. ${live}`;
}

/**
 * The AI rules tab of the admin property page: the rules this property's guests get, on a read-only canvas, with where
 * each rule comes from. See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
export function PropertyAiRules({
    aiRules,
    propertyName,
}: {
    aiRules: AiRules;
    propertyName: string;
}) {
    const [picked, setPicked] = useState<Picked | null>(null);

    if (aiRules.liveNumber === null) {
        return (
            <EmptyState
                icon={Sparkles}
                title="No rules of its own yet"
                description="Guests get the Default template's live rules."
            />
        );
    }

    return (
        <div className="flex size-full min-h-96 flex-col gap-3">
            <p className="text-sm text-muted-foreground">
                {versionLine(aiRules, propertyName)}
            </p>
            <div className="flex min-h-96 flex-1 overflow-hidden rounded-lg border">
                <div className="min-w-0 flex-1">
                    <AiFlowCanvas
                        rules={aiRules.rules}
                        picked={picked}
                        tools={aiRules.tools}
                        readOnly
                        onPick={setPicked}
                    />
                </div>
                <AiRuleReadPanel
                    rules={aiRules.rules}
                    picked={picked}
                    onPick={setPicked}
                />
            </div>
        </div>
    );
}
