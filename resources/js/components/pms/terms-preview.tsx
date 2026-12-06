import { Fragment } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

const placeholderPattern = /\{\{\s*([a-z_]+)\s*\}\}/g;
const taskPattern = /^\s*[-*+]\s+\[[ xX]\]\s+(.+?)\s*$/;
const bulletPattern = /^\s*[-*+]\s+(.+?)\s*$/;
const numberedPattern = /^\s*\d+[.)]\s+(.+?)\s*$/;
const bookingDetailsPattern = /^\s*\{\{\s*booking_details\s*\}\}\s*$/;

/** Fills `{{name}}` with the server's values. A name the server did not send stays as written. */
export function fillPlaceholders(
    body: string,
    values: Record<string, string>,
): string {
    return body.replace(
        placeholderPattern,
        (match, name: string) => values[name] ?? match,
    );
}

/** How many tick boxes a terms text makes. The server allows at most 10. */
export function countChecklistItems(body: string): number {
    return body.split('\n').filter((line) => taskPattern.test(line)).length;
}

/** True when the text has a `{{booking_details}}` line. Without one, a letter prints the box after the text. */
export function hasBookingDetails(body: string): boolean {
    return body.split('\n').some((line) => bookingDetailsPattern.test(line));
}

/** Bold and italic only. Anything else shows as typed, and nothing is ever injected as HTML. */
function inline(text: string): ReactNode[] {
    return text.split(/(\*\*[^*]+\*\*|\*[^*]+\*)/g).map((part, index) => {
        if (part.startsWith('**') && part.endsWith('**') && part.length > 4) {
            return <strong key={index}>{part.slice(2, -2)}</strong>;
        }

        if (part.startsWith('*') && part.endsWith('*') && part.length > 2) {
            return <em key={index}>{part.slice(1, -1)}</em>;
        }

        return <Fragment key={index}>{part}</Fragment>;
    });
}

type Block =
    | { type: 'heading'; level: number; text: string }
    | { type: 'paragraph'; text: string }
    | { type: 'list'; ordered: boolean; items: string[] }
    | { type: 'tasks'; items: string[] }
    | { type: 'bookingDetails' };

function parse(body: string, withBookingDetails: boolean): Block[] {
    const blocks: Block[] = [];

    for (const line of body.split('\n')) {
        if (withBookingDetails && bookingDetailsPattern.test(line)) {
            blocks.push({ type: 'bookingDetails' });

            continue;
        }

        const last = blocks[blocks.length - 1];
        const heading = /^(#{1,3})\s+(.+?)\s*$/.exec(line);
        const task = taskPattern.exec(line);
        const bullet = bulletPattern.exec(line);
        const numbered = numberedPattern.exec(line);

        if (line.trim() === '') {
            blocks.push({ type: 'paragraph', text: '' });
        } else if (heading) {
            blocks.push({
                type: 'heading',
                level: heading[1].length,
                text: heading[2],
            });
        } else if (task) {
            if (last?.type === 'tasks') {
                last.items.push(task[1]);
            } else {
                blocks.push({ type: 'tasks', items: [task[1]] });
            }
        } else if (bullet || numbered) {
            const ordered = !bullet;
            const text = (bullet ?? numbered)![1];

            if (last?.type === 'list' && last.ordered === ordered) {
                last.items.push(text);
            } else {
                blocks.push({ type: 'list', ordered, items: [text] });
            }
        } else if (last?.type === 'paragraph' && last.text !== '') {
            last.text += ` ${line.trim()}`;
        } else if (last?.type === 'paragraph') {
            last.text = line.trim();
        } else {
            blocks.push({ type: 'paragraph', text: line.trim() });
        }
    }

    return blocks.filter((block) => block.type !== 'paragraph' || block.text);
}

/**
 * The terms as a guest sees them: the text, with each checklist item as a tick box where the author wrote it.
 * Drawn in the browser from the editor text, so it follows every keystroke.
 * The boxes are read-only until `onToggle` is given. An item's position is its order in the whole text.
 * A letter passes `bookingDetails`, drawn where the `{{booking_details}}` line is.
 */
export function TermsPreview({
    body,
    values,
    ticks = [],
    onToggle,
    bookingDetails,
    styles,
}: {
    body: string;
    values: Record<string, string>;
    /** Positions of the ticked items. */
    ticks?: number[];
    onToggle?: (position: number, checked: boolean) => void;
    bookingDetails?: ReactNode;
    /** The Print configuration sizes, inside a document preview. Without them the text is the app's small size. */
    styles?: { text: CSSProperties; heading: CSSProperties };
}) {
    const blocks = parse(
        fillPlaceholders(body, values),
        bookingDetails !== undefined,
    );
    let nextPosition = 0;

    return (
        <div
            className={cn('flex flex-col', styles ? 'gap-2' : 'gap-3 text-sm')}
            style={styles?.text}
        >
            {blocks.map((block, index) => {
                if (block.type === 'heading') {
                    return block.level === 1 ? (
                        <h4
                            key={index}
                            className={cn(
                                'font-semibold',
                                !styles && 'text-base',
                            )}
                            style={styles?.heading}
                        >
                            {inline(block.text)}
                        </h4>
                    ) : (
                        <h5
                            key={index}
                            className="mt-1 font-semibold"
                            style={styles?.heading}
                        >
                            {inline(block.text)}
                        </h5>
                    );
                }

                if (block.type === 'bookingDetails') {
                    return <Fragment key={index}>{bookingDetails}</Fragment>;
                }

                if (block.type === 'paragraph') {
                    return <p key={index}>{inline(block.text)}</p>;
                }

                if (block.type === 'tasks') {
                    return (
                        <ul key={index} className="flex flex-col gap-2">
                            {block.items.map((item) => {
                                const position = nextPosition++;

                                return (
                                    <li key={position}>
                                        <label className="flex items-start gap-2">
                                            <Checkbox
                                                disabled={!onToggle}
                                                checked={ticks.includes(
                                                    position,
                                                )}
                                                onCheckedChange={(checked) =>
                                                    onToggle?.(
                                                        position,
                                                        checked,
                                                    )
                                                }
                                                aria-label={item}
                                                className="mt-0.5"
                                            />
                                            <span>{inline(item)}</span>
                                        </label>
                                    </li>
                                );
                            })}
                        </ul>
                    );
                }

                const List = block.ordered ? 'ol' : 'ul';

                return (
                    <List
                        key={index}
                        className={
                            block.ordered
                                ? 'ml-5 list-decimal'
                                : 'ml-5 list-disc'
                        }
                    >
                        {block.items.map((item, position) => (
                            <li key={position}>{inline(item)}</li>
                        ))}
                    </List>
                );
            })}
        </div>
    );
}
