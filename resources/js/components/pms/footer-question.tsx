import { Button } from '@/components/ui/button';

/** A question in the footer. The sheet is already the one overlay, so it cannot open an AlertDialog. */
export function FooterQuestion({
    question,
    confirmLabel,
    cancelLabel,
    onConfirm,
    onCancel,
}: {
    question: string;
    confirmLabel: string;
    cancelLabel: string;
    onConfirm: () => void;
    onCancel: () => void;
}) {
    return (
        <div role="alert" className="flex flex-wrap items-center gap-2 text-sm">
            <span>{question}</span>
            <Button variant="destructive" size="sm" onClick={onConfirm}>
                {confirmLabel}
            </Button>
            <Button variant="outline" size="sm" onClick={onCancel}>
                {cancelLabel}
            </Button>
        </div>
    );
}
