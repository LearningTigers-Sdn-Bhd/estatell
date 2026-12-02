import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { issue, issueAll } from '@/routes/finance/owner-statements';

type Target =
    | { unitOwner: number; ownerName: string; revision: number | null }
    | { newCount: number; revisionCount: number };

export function IssueDialog({
    month,
    target,
    onClose,
}: {
    month: string;
    target: Target;
    onClose: () => void;
}) {
    const all = 'newCount' in target;
    const revision = all ? null : target.revision;
    const form = useForm({ revision: revision ?? 0 });

    return (
        <FormOverlay
            variant="dialog"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title={
                all
                    ? 'Issue all statements?'
                    : revision === null
                      ? 'Issue statement?'
                      : `Replace revision ${revision}?`
            }
            description={
                all
                    ? 'Up-to-date statements will be skipped.'
                    : revision === null
                      ? `${target.ownerName} will see this statement in the owner portal.`
                      : 'The owner will see the new one.'
            }
            errors={{ form: form.errors.revision }}
            onSubmit={() =>
                form.post(
                    all
                        ? issueAll.url({ month })
                        : issue.url({ month, unitOwner: target.unitOwner }),
                    { preserveScroll: true, onSuccess: onClose },
                )
            }
            submitLabel={
                all ? 'Issue all' : revision === null ? 'Issue' : 'Reissue'
            }
            processing={form.processing}
        >
            {all && (
                <ul className="flex flex-col gap-1 text-sm tabular-nums">
                    <li>{target.newCount} to issue</li>
                    <li>{target.revisionCount} to reissue</li>
                </ul>
            )}
        </FormOverlay>
    );
}
