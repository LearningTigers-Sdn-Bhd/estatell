import type { documentStyles } from '@/components/pms/print-styles';
import { cn } from '@/lib/utils';

type Props = {
    heading: string;
    rows: { label: string; lines: string[] }[];
    /** Names the section for screen readers when the heading is not enough. */
    label?: string;
    /** The Print design sizes, inside a document preview. */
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
            className={cn('flex flex-col gap-2', !styles && 'text-sm')}
        >
            <h5
                className={styles ? 'font-bold' : 'font-semibold'}
                style={styles?.heading}
            >
                {heading}
            </h5>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                {rows.map((row) => (
                    <div key={row.label} className="contents">
                        <dt
                            className={cn(
                                'flex justify-between gap-3',
                                styles && 'text-muted-foreground',
                            )}
                        >
                            {row.label}
                            <span aria-hidden="true">:</span>
                        </dt>
                        <dd className="flex min-w-0 flex-col">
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
