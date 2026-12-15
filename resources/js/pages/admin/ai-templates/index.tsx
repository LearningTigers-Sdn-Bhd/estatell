import { Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    Bot,
    CircleCheck,
    Copy,
    Ellipsis,
    PencilLine,
    Plus,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import { DeleteAiTemplateDialog } from '@/components/pms/ai-templates/delete-ai-template-dialog';
import { NewAiTemplateDialog } from '@/components/pms/ai-templates/new-ai-template-dialog';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { PageHeader } from '@/components/pms/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { dashboard } from '@/routes/admin';
import { index, show } from '@/routes/admin/ai-templates';
import { update as updateStatus } from '@/routes/admin/ai-templates/status';

type Template = App.Data.AiAssistant.AiTemplateData;

/** The order of the Availability buttons. */
const statusOrder = ['available', 'retired', 'draft'];

const statusIcons: Record<string, LucideIcon> = {
    available: CircleCheck,
    retired: Archive,
    draft: PencilLine,
};

export default function AiTemplatesIndex({
    templates,
    copyOptions,
    statusOptions,
}: {
    templates: Template[];
    copyOptions: EnumOption[];
    statusOptions: EnumOption[];
}) {
    const [adding, setAdding] = useState(false);
    const [copyFromId, setCopyFromId] = useState<string | undefined>();
    const [deleting, setDeleting] = useState<Template | null>(null);
    const [search, setSearch] = useState('');
    const [moving, setMoving] = useState<number | null>(null);
    const orderedStatuses = useMemo(
        () =>
            [...statusOptions].sort(
                (first, second) =>
                    statusOrder.indexOf(first.value) -
                    statusOrder.indexOf(second.value),
            ),
        [statusOptions],
    );

    const visible = useMemo(() => {
        const term = search.trim().toLowerCase();

        return templates.filter(
            (template) =>
                term === '' ||
                template.name.toLowerCase().includes(term) ||
                template.key.toLowerCase().includes(term),
        );
    }, [templates, search]);

    function add(fromId?: string) {
        setCopyFromId(fromId);
        setAdding(true);
    }

    function move(template: Template, status: string) {
        router.put(
            updateStatus.url(template.id),
            { status },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setMoving(template.id),
                onFinish: () => setMoving(null),
            },
        );
    }

    return (
        <>
            <Head title="AI templates" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="AI templates"
                    description="The rules the AI assistant follows when it chats with guests. Each property gets a copy of one template. A new template is a draft until you publish it and make it available."
                    actions={
                        <Button onClick={() => add()}>
                            <Plus data-icon="inline-start" />
                            Add template
                        </Button>
                    }
                />

                <FilterBar
                    search={search}
                    onSearchChange={setSearch}
                    searchPlaceholder="Search by name or key"
                />

                <div className="overflow-hidden rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-px">
                                    Availability
                                </TableHead>
                                <TableHead>Template</TableHead>
                                <TableHead>Version</TableHead>
                                <TableHead className="text-right">
                                    Properties
                                </TableHead>
                                <TableHead>Last published</TableHead>
                                <TableHead>
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {visible.map((template) => (
                                <TableRow key={template.id}>
                                    <TableCell>
                                        <ToggleGroup
                                            variant="outline"
                                            size="sm"
                                            spacing={0}
                                            value={[template.status.value]}
                                            disabled={moving === template.id}
                                            onValueChange={(value) =>
                                                value[0] &&
                                                value[0] !==
                                                    template.status.value &&
                                                move(template, value[0])
                                            }
                                            aria-label={`Availability of ${template.name}`}
                                        >
                                            {orderedStatuses.map((option) => {
                                                const Icon =
                                                    statusIcons[option.value];

                                                return (
                                                    <ToggleGroupItem
                                                        key={option.value}
                                                        value={option.value}
                                                        disabled={
                                                            option.value !==
                                                                template.status
                                                                    .value &&
                                                            !template.transitions.some(
                                                                (transition) =>
                                                                    transition.value ===
                                                                    option.value,
                                                            )
                                                        }
                                                    >
                                                        {Icon && (
                                                            <Icon data-icon="inline-start" />
                                                        )}
                                                        {option.label}
                                                    </ToggleGroupItem>
                                                );
                                            })}
                                        </ToggleGroup>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-col">
                                            <span className="flex items-center gap-2 font-medium">
                                                <Link
                                                    href={show(template.id)}
                                                    className="hover:underline"
                                                >
                                                    {template.name}
                                                </Link>
                                                {template.isDefault && (
                                                    <Badge variant="secondary">
                                                        New properties
                                                    </Badge>
                                                )}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {template.key}
                                            </span>
                                        </div>
                                    </TableCell>
                                    <TableCell className="tabular-nums">
                                        {template.liveNumber === null ? (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        ) : (
                                            `v${template.liveNumber}`
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {template.propertiesCount}
                                    </TableCell>
                                    <TableCell>
                                        <DateText
                                            date={template.lastPublishedOn}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex items-center justify-end">
                                            <DropdownMenu>
                                                <DropdownMenuTrigger
                                                    render={
                                                        <Button
                                                            variant="ghost"
                                                            size="icon-sm"
                                                            aria-label={`Actions for ${template.name}`}
                                                        />
                                                    }
                                                >
                                                    <Ellipsis />
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuItem
                                                        disabled={
                                                            template.liveNumber ===
                                                            null
                                                        }
                                                        onClick={() =>
                                                            add(
                                                                String(
                                                                    template.id,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <Copy />
                                                        <span className="flex flex-col">
                                                            Duplicate
                                                            {template.liveNumber ===
                                                                null && (
                                                                <span className="text-xs text-muted-foreground">
                                                                    Publish it
                                                                    first
                                                                </span>
                                                            )}
                                                        </span>
                                                    </DropdownMenuItem>
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onClick={() =>
                                                            setDeleting(
                                                                template,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                        Delete
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                            {visible.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell colSpan={6}>
                                        <EmptyState
                                            icon={Bot}
                                            title={
                                                search === ''
                                                    ? 'No AI templates yet'
                                                    : 'No templates match your search'
                                            }
                                            description={
                                                search === ''
                                                    ? 'Default is added when the AI rules are set up.'
                                                    : undefined
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </div>
            </div>

            <NewAiTemplateDialog
                open={adding}
                onOpenChange={setAdding}
                copyOptions={copyOptions}
                copyFromId={copyFromId}
            />
            <DeleteAiTemplateDialog
                template={deleting}
                onOpenChange={(open) => !open && setDeleting(null)}
            />
        </>
    );
}

AiTemplatesIndex.layout = {
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'AI templates', href: index() },
    ],
};
