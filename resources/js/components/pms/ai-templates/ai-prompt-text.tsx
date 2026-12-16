import { cn } from '@/lib/utils';

/** Prompt text word for word, with each {placeholder} for a property's own value greyed out. */
export function AiPromptText({
    text,
    className,
}: {
    text: string;
    className?: string;
}) {
    return (
        <p
            className={cn(
                'text-sm wrap-anywhere whitespace-pre-wrap',
                className,
            )}
        >
            {text.split(/(\{[^}]+\})/).map((piece, i) =>
                /^\{[^}]+\}$/.test(piece) ? (
                    <span
                        key={i}
                        className="rounded-sm bg-muted px-1 text-muted-foreground"
                    >
                        {piece}
                    </span>
                ) : (
                    piece
                ),
            )}
        </p>
    );
}
