import { Workflow } from 'lucide-react';
import type { ReactNode } from 'react';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { show } from '@/routes/admin/ai-templates';

/**
 * The tabs of one AI template. Only built tabs are listed; Prompt preview, Test cases and Versions come with the
 * commits that build them. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function aiTemplateTabs(templateId: number): TabLink[] {
    return [
        {
            value: 'flow',
            label: 'Flow',
            icon: Workflow,
            href: show(templateId),
        },
    ];
}

export function AiTemplateTabs({
    templateId,
    activeTab,
    children,
}: {
    templateId: number;
    activeTab: 'flow';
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
