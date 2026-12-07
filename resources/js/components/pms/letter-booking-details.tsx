import type { documentStyles } from '@/components/pms/print-styles';
import { cn } from '@/lib/utils';

type Props = {
    heading: string;
    rows: { label: string; lines: string[] }[];
    /** Names the section for screen readers when the heading is not enough. */
    label?: string;
    /** The Print configuration sizes, inside a document preview. */
    styles?: ReturnType<typeof documentStyles>;
};

/** The booking details inside a confirmation letter: plain "label : value" lines, as the PDF prints them. */
export function LetterBookingDetails({
    heading,
    rows,
    label = heading,
    styles,
}: Props) {
    return (
        <section
            aria-label={label}
            className={cn(
                'flex flex-col gap-2',
                styles ? 'mt-1 mb-1' : 'text-sm',
            )}
        >
            <h5
                className={styles ? 'font-bold' : 'font-semibold'}
                style={styles?.heading}
            >
                {heading}
            </h5>
            <dl
                className={
                    styles
                        ? 'flex flex-col gap-1'
                        : 'grid grid-cols-[auto_1fr] gap-x-4 gap-y-1'
                }
            >
                {rows.map((row) => (
                    <div
                        key={row.label}
                        className={styles ? 'flex' : 'contents'}
                    >
                        <dt
                            className={cn(
                                'flex',
                                styles
                                    ? 'w-24 shrink-0 text-muted-foreground'
                                    : 'justify-between gap-3',
                            )}
                        >
                            {row.label}
                            {!styles && <span aria-hidden="true">:</span>}
                        </dt>
                        {styles && (
                            <span aria-hidden="true" className="w-3 shrink-0">
                                :
                            </span>
                        )}
                        <dd className="flex min-w-0 flex-1 flex-col">
                            {row.lines.map((line, index) => (
                                <span key={index}>{line}</span>
                            ))}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
