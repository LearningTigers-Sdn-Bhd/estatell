import { Accordion } from '@base-ui/react/accordion';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

export type LandingAccordionItem = {
    title: string;
    body: ReactNode;
};

const sizes = {
    md: {
        trigger: 'py-5 text-lg',
        icon: 'size-4',
    },
    lg: {
        trigger: 'min-h-11 py-6 text-xl sm:text-2xl',
        icon: 'size-6',
    },
};

/**
 * The landing page accordion (Platform features and the FAQs). Landing only: the signed-in app does not use it.
 *
 * Panels slide open and shut. An invisible copy of every closed row plus the tallest body sits in the same grid
 * cell, so the list always keeps the height of its tallest open state at every screen width and the section never
 * jumps. One item is always open: opening another closes it, and the open one cannot be closed.
 */
export function LandingAccordion({
    items,
    size = 'md',
    className = '',
}: {
    items: LandingAccordionItem[];
    size?: keyof typeof sizes;
    className?: string;
}) {
    const [open, setOpen] = useState<string[]>(
        items.length > 0 ? [items[0].title] : [],
    );
    const style = sizes[size];
    const rowClass = `flex w-full items-center justify-between gap-6 text-left font-medium tracking-tight ${style.trigger}`;

    return (
        <div className={`grid ${className}`}>
            <Accordion.Root
                value={open}
                onValueChange={(next) => {
                    if (next.length > 0) {
                        setOpen(next as string[]);
                    }
                }}
                hiddenUntilFound
                className="col-start-1 row-start-1 self-start"
            >
                {items.map((item) => (
                    <Accordion.Item
                        key={item.title}
                        value={item.title}
                        className="border-b border-border"
                    >
                        <Accordion.Header>
                            <Accordion.Trigger
                                className={`group/trigger cursor-pointer transition-colors hover:text-primary focus-visible:outline-ring data-panel-open:text-primary motion-reduce:transition-none dark:hover:text-chart-1 dark:data-panel-open:text-chart-1 ${rowClass}`}
                            >
                                <span className="text-balance">
                                    {item.title}
                                </span>
                                <Plus
                                    className={`${style.icon} shrink-0 transition-transform duration-300 group-data-panel-open/trigger:rotate-45 motion-reduce:transition-none`}
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                            </Accordion.Trigger>
                        </Accordion.Header>
                        <Accordion.Panel className="h-(--accordion-panel-height) overflow-hidden transition-[height] duration-300 ease-out data-ending-style:h-0 data-starting-style:h-0 motion-reduce:transition-none">
                            {item.body}
                        </Accordion.Panel>
                    </Accordion.Item>
                ))}
            </Accordion.Root>

            <div
                aria-hidden="true"
                inert
                className="pointer-events-none invisible col-start-1 row-start-1 select-none"
            >
                {items.map((item) => (
                    <div
                        key={item.title}
                        className={`border-b border-border ${rowClass}`}
                    >
                        <span className="text-balance">{item.title}</span>
                        <Plus
                            className={`${style.icon} shrink-0`}
                            strokeWidth={1.5}
                        />
                    </div>
                ))}
                <div className="grid">
                    {items.map((item) => (
                        <div
                            key={item.title}
                            className="col-start-1 row-start-1"
                        >
                            {item.body}
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}
