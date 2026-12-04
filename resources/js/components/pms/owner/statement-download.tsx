import { Download } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import { pdf } from '@/routes/owner/statement';

export function StatementDownload({
    propertyCode,
    month,
    label,
    compact = false,
}: {
    propertyCode: string;
    month: string;
    label: string;
    compact?: boolean;
}) {
    return (
        <a
            href={pdf.url({ property: propertyCode, month })}
            className={buttonVariants({
                variant: 'outline',
                size: compact ? 'icon' : 'default',
                className: compact ? 'max-md:size-11' : 'max-md:min-h-11',
            })}
            aria-label={compact ? `Download ${label} PDF` : undefined}
        >
            <Download data-icon="inline-start" aria-hidden />
            {!compact && 'Download PDF'}
        </a>
    );
}
