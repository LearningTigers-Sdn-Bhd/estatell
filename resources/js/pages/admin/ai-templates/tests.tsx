import { Head, Link } from '@inertiajs/react';
import { CircleAlert, MessageCircleQuestion } from 'lucide-react';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { AiTestChat } from '@/components/pms/ai-templates/ai-test-chat';
import { EmptyState } from '@/components/pms/empty-state';
import { PageHeader } from '@/components/pms/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes/admin';
import { index, show } from '@/routes/admin/ai-templates';
import { edit, index as tests } from '@/routes/admin/ai-templates/tests';

type Template = App.Data.AiAssistant.AiTemplateTestsData;

/** The header line: which version the tests use and what guests get. */
function versionState(template: Template): string {
    if (template.liveNumber === null) {
        return 'Tests use the saved draft. Not published yet, so no property can use it.';
    }

    if (template.testsDraft) {
        return `Tests use the saved draft. Guests still get v${template.liveNumber}.`;
    }

    return `Tests use v${template.liveNumber}, the live version.`;
}

export default function AiTemplateTests({ template }: { template: Template }) {
    return (
        <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
            <Head title={`${template.name} test cases`} />
            <PageHeader
                back={{ href: index(), label: 'AI templates' }}
                title={template.name}
                description={versionState(template)}
            />

            <AiTemplateTabs templateId={template.id} activeTab="tests">
                <div className="grid min-h-0 flex-1 grid-cols-1 gap-1.5 overflow-y-auto lg:grid-cols-[minmax(0,1fr)_28rem] lg:grid-rows-[minmax(0,1fr)] lg:overflow-hidden">
                    <div className="h-144 min-h-0 overflow-hidden rounded-xl border bg-card lg:order-2 lg:h-auto">
                        <AiTestChat template={template} />
                    </div>
                    <div className="flex min-h-0 flex-col gap-4 rounded-xl border bg-card p-4 lg:order-1 lg:overflow-y-auto">
                        {template.leftOutRules.length > 0 && (
                            <Alert variant="destructive">
                                <CircleAlert />
                                <AlertTitle>
                                    {template.leftOutRules.length === 1
                                        ? '1 rule is left out'
                                        : `${template.leftOutRules.length} rules are left out`}
                                </AlertTitle>
                                <AlertDescription>
                                    {template.leftOutRules.join(', ')} cannot be
                                    built yet. Fix them on the Flow tab.
                                </AlertDescription>
                            </Alert>
                        )}
                        {template.cases.length === 0 ? (
                            <EmptyState
                                icon={MessageCircleQuestion}
                                title="No test cases yet"
                                description="Chat with the AI as a guest, then choose Save as test case."
                            />
                        ) : (
                            <div className="overflow-hidden rounded-lg border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Case</TableHead>
                                            <TableHead>Group</TableHead>
                                            <TableHead>Where</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {template.cases.map((testCase) => (
                                            <TableRow key={testCase.id}>
                                                <TableCell className="whitespace-normal">
                                                    <Link
                                                        href={edit({
                                                            aiTemplate:
                                                                template.id,
                                                            testCase:
                                                                testCase.id,
                                                        })}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {testCase.name}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>
                                                    {testCase.group}
                                                </TableCell>
                                                <TableCell>
                                                    {testCase.place}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </div>
                </div>
            </AiTemplateTabs>
        </div>
    );
}

AiTemplateTests.layout = (props: { template: Template }) => ({
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'AI templates', href: index() },
        { title: props.template.name, href: show(props.template.id) },
        { title: 'Test cases', href: tests(props.template.id) },
    ],
    variant: 'fixed' as const,
});
