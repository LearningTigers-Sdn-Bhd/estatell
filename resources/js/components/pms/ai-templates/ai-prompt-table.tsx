import { ChevronRight, Lock } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { AiPromptText } from '@/components/pms/ai-templates/ai-prompt-text';
import { AiToolIcon } from '@/components/pms/ai-templates/ai-tool-icon';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';

type Place = App.Data.AiAssistant.AiPromptPlaceData;
type Rule = App.Data.AiAssistant.AiPromptRuleData;

const ruleGroups = [
    { trigger: 'always', title: 'Always' },
    { trigger: 'when', title: 'When the guest…' },
];

function ruleSummary(rules: Rule[]): string {
    const leftOut = rules.filter((rule) => rule.leftOut !== null).length;
    const used = rules.length - leftOut;

    return [
        used === 1 ? '1 rule' : `${used} rules`,
        ...(leftOut > 0 ? [`${leftOut} left out`] : []),
    ].join(' · ');
}

function GroupRow({
    title,
    summary,
    icon,
    open,
    onToggle,
}: {
    title: string;
    summary: string;
    icon?: ReactNode;
    open: boolean;
    onToggle: () => void;
}) {
    return (
        <TableRow className="bg-muted hover:bg-muted">
            <TableCell colSpan={3} className="p-0">
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={onToggle}
                    className="flex w-full min-w-0 items-center gap-2 p-2 text-left font-medium"
                >
                    <ChevronRight
                        aria-hidden
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground transition-transform',
                            open && 'rotate-90',
                        )}
                    />
                    {icon}
                    <span className="min-w-0 truncate">{title}</span>
                    <span className="shrink-0 font-normal text-muted-foreground tabular-nums">
                        {summary}
                    </span>
                </button>
            </TableCell>
        </TableRow>
    );
}

function RuleRow({ rule }: { rule: Rule }) {
    const isLeftOut = rule.leftOut !== null;

    return (
        <TableRow className={cn(isLeftOut && 'text-muted-foreground')}>
            <TableCell className="align-top whitespace-normal">
                <span className="flex items-start gap-1.5 font-medium">
                    <span className="min-w-0 wrap-anywhere">{rule.name}</span>
                    {rule.isLocked && (
                        <Lock
                            role="img"
                            aria-label="Locked"
                            className="mt-0.5 size-3.5 shrink-0 text-muted-foreground"
                        />
                    )}
                </span>
            </TableCell>
            <TableCell className="align-top whitespace-normal">
                {isLeftOut ? (
                    <p>Left out: {rule.leftOut}</p>
                ) : (
                    <p className="max-w-prose wrap-anywhere whitespace-pre-wrap first-letter:uppercase">
                        {rule.text}
                    </p>
                )}
            </TableCell>
            <TableCell className="align-top whitespace-normal">
                <ul className="flex flex-col gap-1.5">
                    {rule.tools.map((tool) => (
                        <li
                            key={tool.value}
                            className="flex items-center gap-2"
                        >
                            <AiToolIcon tool={tool.value} size="sm" />
                            {tool.label}
                        </li>
                    ))}
                </ul>
            </TableCell>
        </TableRow>
    );
}

/**
 * The prompt of one place as a grouped table: a group row per section in prompt order, with the template's rules as one
 * row each under Always and When. A rule the place does not get stays in its group, in grey, with why. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
 */
export function AiPromptTable({ place }: { place: Place }) {
    const [open, setOpen] = useState(() =>
        ruleGroups.map((group) => group.title),
    );
    const groupProps = (title: string) => ({
        title,
        open: open.includes(title),
        onToggle: () =>
            setOpen((current) =>
                current.includes(title)
                    ? current.filter((item) => item !== title)
                    : [...current, title],
            ),
    });

    return (
        <div className="shrink-0 overflow-hidden rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-1/4">Rule</TableHead>
                        <TableHead>What the AI reads</TableHead>
                        <TableHead className="w-1/5">Tools</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {place.parts.map((part) =>
                        part.source === null ? (
                            ruleGroups.map(({ trigger, title }) => {
                                const rules = place.rules.filter(
                                    (rule) => rule.trigger === trigger,
                                );

                                return (
                                    <Fragment key={trigger}>
                                        <GroupRow
                                            {...groupProps(title)}
                                            summary={ruleSummary(rules)}
                                            icon={<AiKindIcon kind={trigger} />}
                                        />
                                        {open.includes(title) &&
                                            rules.map((rule, i) => (
                                                <RuleRow key={i} rule={rule} />
                                            ))}
                                    </Fragment>
                                );
                            })
                        ) : (
                            <Fragment key={part.title}>
                                <GroupRow
                                    {...groupProps(part.title)}
                                    summary={part.source}
                                />
                                {open.includes(part.title) && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={3}
                                            className="whitespace-normal"
                                        >
                                            <AiPromptText
                                                text={part.text}
                                                className="max-w-prose"
                                            />
                                        </TableCell>
                                    </TableRow>
                                )}
                            </Fragment>
                        ),
                    )}
                </TableBody>
            </Table>
        </div>
    );
}
