import { Head } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ExternalLink,
    Eye,
    TableProperties,
} from 'lucide-react';
import { Fragment, useMemo } from 'react';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { AutoSaveStatus } from '@/components/pms/auto-save-status';
import { ChoiceCards } from '@/components/pms/settings/choice-cards';
import type { ChoiceOption } from '@/components/pms/settings/choice-cards';
import {
    confirmationLetterBreadcrumbs,
    confirmationLetterTabs,
} from '@/components/pms/settings/confirmation-letter-tabs';
import { ConfirmationLetterSample } from '@/components/pms/settings/confirmation-letter-sample';
import type { DocumentSampleProps } from '@/components/pms/settings/document-sample-preview';
import { TabLinks } from '@/components/pms/tab-links';
import { Workspace } from '@/components/pms/workspace';
import { Button, buttonVariants } from '@/components/ui/button';
import { FieldDescription, FieldLegend, FieldSet } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useAutoSave } from '@/hooks/use-auto-save';
import { sample, update } from '@/routes/settings/confirmation-letter';

type Block = App.Data.Property.ConfirmationLetterBlockData;
type Layout = { title: App.Enums.ConfirmationLetterTitle; blocks: Block[] };

/** A block with its own line, and the blocks that add to that line. They move together. */
type Unit = { block: Block; children: Block[] };

const toUnits = (blocks: Block[]): Unit[] =>
    blocks.reduce<Unit[]>((units, block) => {
        if (block.parent && units.length > 0) {
            units[units.length - 1].children.push(block);
        } else {
            units.push({ block, children: [] });
        }

        return units;
    }, []);

const request = (value: Layout) => ({
    url: update.url(),
    data: {
        title: value.title,
        blocks: Object.fromEntries(
            value.blocks.map((block) => [block.block, block.visible]),
        ),
        order: value.blocks.map((block) => block.block),
    },
});

/**
 * Settings › Confirmation letter › Layout: the title, and which blocks print in what order. A block moves only
 * inside its section, and the blocks that add to a line move with it. Every change saves by itself, with the
 * preview in the right rail. See docs/12-reservations/17-confirmation-letter.md#settings-ui.
 */
export default function ConfirmationLetterLayout({
    title,
    titles,
    blocks,
    print,
    sampleDocument,
    bankAccounts,
}: {
    title: App.Enums.ConfirmationLetterTitle;
    titles: ChoiceOption[];
    blocks: Block[];
    print: App.Data.Property.PrintSettingsData;
    sampleDocument: DocumentSampleProps;
    bankAccounts: string[];
}) {
    // One object per server copy: the hook re-reads the server copy whenever this changes.
    const server = useMemo<Layout>(() => ({ title, blocks }), [title, blocks]);
    const form = useAutoSave(server, request);
    const units = toUnits(form.value.blocks);
    const titleLabel =
        titles.find((option) => option.value === form.value.title)?.label ??
        'Booking confirmation';

    const setVisible = (name: Block['block'], visible: boolean) =>
        form.change({
            ...form.value,
            blocks: form.value.blocks.map((block) =>
                block.block === name ? { ...block, visible } : block,
            ),
        });

    const canMove = (index: number, step: -1 | 1) =>
        units[index + step]?.block.section === units[index].block.section;

    const move = (index: number, step: -1 | 1) => {
        const next = [...units];
        [next[index], next[index + step]] = [next[index + step], next[index]];

        form.change({
            ...form.value,
            blocks: next.flatMap((unit) => [unit.block, ...unit.children]),
        });
    };

    const row = (block: Block, unitIndex: number | null) => (
        <TableRow key={block.block}>
            <TableCell>
                <Switch
                    size="sm"
                    checked={block.visible}
                    disabled={block.locked}
                    aria-label={`Print ${block.label}`}
                    onCheckedChange={(visible) =>
                        setVisible(block.block, visible)
                    }
                />
            </TableCell>
            <TableCell>
                <div
                    className={
                        unitIndex === null
                            ? 'flex min-w-0 flex-col gap-0.5 ps-6'
                            : 'flex min-w-0 flex-col gap-0.5'
                    }
                >
                    <span className="font-medium">{block.label}</span>
                    <span className="text-xs text-muted-foreground">
                        {block.description}
                        {block.locked && ' Always prints.'}
                        {block.price && ' Hidden for company bookings.'}
                    </span>
                </div>
            </TableCell>
            <TableCell>
                {unitIndex !== null && (
                    <div className="flex justify-end">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label={`Move ${block.label} up`}
                            disabled={!canMove(unitIndex, -1)}
                            onClick={() => move(unitIndex, -1)}
                        >
                            <ArrowUp />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label={`Move ${block.label} down`}
                            disabled={!canMove(unitIndex, 1)}
                            onClick={() => move(unitIndex, 1)}
                        >
                            <ArrowDown />
                        </Button>
                    </div>
                )}
            </TableCell>
        </TableRow>
    );

    return (
        <>
            <Head title="Confirmation letter" />
            <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
                <PageHeader
                    title="Confirmation letter"
                    description="The letter that confirms a stay to the guest, in their language."
                />
                <TabLinks
                    activeTab="layout"
                    tabs={confirmationLetterTabs()}
                    triggerClassName="md:min-w-0"
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
                >
                    <Workspace
                        asideLabel="Preview"
                        asideWidth="wide"
                        aside={
                            <section className="flex flex-col gap-4">
                                <PanelHeading
                                    icon={Eye}
                                    title="Preview"
                                    description="A sample letter with your layout. The text comes from the Letters tab."
                                />
                                <ConfirmationLetterSample
                                    title={titleLabel}
                                    blocks={form.value.blocks}
                                    look={print}
                                    sample={sampleDocument}
                                    bankAccounts={bankAccounts}
                                />
                                <a
                                    href={sample.url()}
                                    target="_blank"
                                    rel="noreferrer"
                                    className={buttonVariants({
                                        variant: 'outline',
                                        className: 'self-start',
                                    })}
                                >
                                    <ExternalLink data-icon="inline-start" />
                                    Open sample PDF
                                </a>
                            </section>
                        }
                    >
                        <section className="flex flex-col gap-5 pb-6">
                            <PanelHeading
                                icon={TableProperties}
                                title="Layout"
                                description="The title, and what the letter prints around its text."
                                actions={
                                    <AutoSaveStatus saving={form.saving} />
                                }
                            />
                            <FieldSet>
                                <FieldLegend variant="label">Title</FieldLegend>
                                <FieldDescription>
                                    Prints at the top with the booking reference
                                    and the date. The file name follows it.
                                </FieldDescription>
                                <ChoiceCards
                                    name="title"
                                    options={titles}
                                    value={form.value.title}
                                    onChange={(next) =>
                                        form.change({
                                            ...form.value,
                                            title: next as Layout['title'],
                                        })
                                    }
                                />
                            </FieldSet>
                            <div className="overflow-auto rounded-xl border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="w-28">
                                                Visibility
                                            </TableHead>
                                            <TableHead>Block</TableHead>
                                            <TableHead className="w-24 text-right">
                                                Order
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {units.map((unit, index) => (
                                            <Fragment key={unit.block.block}>
                                                {(index === 0 ||
                                                    units[index - 1].block
                                                        .section !==
                                                        unit.block.section) && (
                                                    <TableRow className="bg-muted/50 hover:bg-muted/50">
                                                        <TableCell
                                                            colSpan={3}
                                                            className="text-xs font-medium text-muted-foreground"
                                                        >
                                                            {
                                                                unit.block
                                                                    .sectionLabel
                                                            }
                                                        </TableCell>
                                                    </TableRow>
                                                )}
                                                {row(unit.block, index)}
                                                {unit.children.map((child) =>
                                                    row(child, null),
                                                )}
                                            </Fragment>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </section>
                    </Workspace>
                </TabLinks>
            </div>
        </>
    );
}

ConfirmationLetterLayout.layout = () => ({
    variant: 'fixed',
    breadcrumbs: confirmationLetterBreadcrumbs('layout'),
});
