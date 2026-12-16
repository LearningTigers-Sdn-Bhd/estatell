import {
    History,
    MessageCircleQuestion,
    ScrollText,
    Workflow,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { preview, show, versions } from '@/routes/admin/ai-templates';
import { index as tests } from '@/routes/admin/ai-templates/tests';

/**
 * The tabs of one AI template. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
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
        {
            value: 'tests',
            label: 'Test cases',
            icon: MessageCircleQuestion,
            href: tests(templateId),
        },
        {
            value: 'versions',
            label: 'Versions',
            icon: History,
            href: versions(templateId),
        },
    ];
}

export function AiTemplateTabs({
    templateId,
    activeTab,
    children,
}: {
    templateId: number;
    activeTab: 'flow' | 'preview' | 'tests' | 'versions';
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
