import { ScrollText, Workflow } from 'lucide-react';
import type { ReactNode } from 'react';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { preview, show } from '@/routes/admin/ai-templates';

/**
 * The tabs of one AI template. Only built tabs are listed; Test cases and Versions come with the commits that build
 * them. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function aiTemplateTabs(templateId: number): TabLink[] {
    return [
        {
            value: 'flow',
            label: 'Flow',
            icon: Workflow,
            href: show(templateId),
        },
        {
            value: 'preview',
            label: 'Prompt preview',
            icon: ScrollText,
            href: preview(templateId),
        },
    ];
}

export function AiTemplateTabs({
    templateId,
    activeTab,
    children,
}: {
    templateId: number;
    activeTab: 'flow' | 'preview';
    children: ReactNode;
}) {
    return (
        <TabLinks
            activeTab={activeTab}
            panelWidth="full"
            panelClassName="flex min-h-0 flex-1 flex-col"
            className="flex min-h-0 flex-1 flex-col"
            tabs={aiTemplateTabs(templateId)}
        >
            {children}
        </TabLinks>
    );
}
