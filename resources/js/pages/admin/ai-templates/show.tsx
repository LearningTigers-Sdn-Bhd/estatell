import { Head } from '@inertiajs/react';
import { Workflow } from 'lucide-react';
import { useState } from 'react';
import { AiBlockPanel } from '@/components/pms/ai-templates/ai-block-panel';
import { AiFlowCanvas } from '@/components/pms/ai-templates/ai-flow-canvas';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { EmptyState } from '@/components/pms/empty-state';
import { PageHeader } from '@/components/pms/page-header';
import { dashboard } from '@/routes/admin';
import { index, show } from '@/routes/admin/ai-templates';

type Template = App.Data.AiAssistant.AiTemplateCanvasData;

/** The header line that says which version the canvas shows and what guests get. */
function versionState(template: Template): string {
    if (template.liveNumber === null) {
        return 'Draft. Not published yet, so no property can use it.';
    }

    if (template.showsDraft) {
        return `Draft saved. Guests still get v${template.liveNumber}.`;
    }

    return `v${template.liveNumber} is live.`;
}

export default function AiTemplateShow({ template }: { template: Template }) {
    const [pickedBlockId, setPickedBlockId] = useState<number | null>(null);
    const pickedRule =
        template.rules.find((rule) =>
            rule.blocks.some((block) => block.id === pickedBlockId),
        ) ?? null;
    const pickedBlock =
        pickedRule?.blocks.find((block) => block.id === pickedBlockId) ?? null;

    return (
        <>
            <Head title={template.name} />

            <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
                <PageHeader
                    back={{ href: index(), label: 'AI templates' }}
                    title={template.name}
                    description={versionState(template)}
                />

                <AiTemplateTabs templateId={template.id} activeTab="flow">
                    {template.rules.length === 0 ? (
                        <EmptyState
                            icon={Workflow}
                            title="No rules yet"
                            description="Adding blocks comes with the editor."
                        />
                    ) : (
                        <div className="flex min-h-96 flex-1 overflow-hidden rounded-lg border">
                            <div className="min-w-0 flex-1">
                                <AiFlowCanvas
                                    rules={template.rules}
                                    pickedBlockId={pickedBlockId}
                                    onPick={setPickedBlockId}
                                />
                            </div>
                            <AiBlockPanel
                                rule={pickedRule}
                                block={pickedBlock}
                            />
                        </div>
                    )}
                </AiTemplateTabs>
            </div>
        </>
    );
}

AiTemplateShow.layout = (props: { template: Template }) => ({
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'AI templates', href: index() },
        { title: props.template.name, href: show(props.template.id) },
    ],
    variant: 'fixed' as const,
});
