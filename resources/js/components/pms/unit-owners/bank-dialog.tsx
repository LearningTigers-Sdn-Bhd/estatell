import { BankForm } from '@/components/pms/owner-statements/bank-form';
import { BankHistory } from '@/components/pms/owner-statements/bank-history';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { update } from '@/routes/settings/unit-owners/bank';

/**
 * An owner's bank details, edited by the operator. Wide on desktop: the form on the left, the change history in its
 * own scrolling panel on the right (as tall as the form, so a long history scrolls). Stacked on a phone.
 */
export function BankDialog({
    unitOwner,
    onClose,
}: {
    unitOwner: App.Data.UnitOwners.UnitOwnerRowData;
    onClose: () => void;
}) {
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
        >
            <DialogContent className="max-h-[90svh] gap-6 overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>Bank details · {unitOwner.name}</DialogTitle>
                    <DialogDescription>
                        Where this owner is paid. The owner can edit these too,
                        and every change is recorded.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-6 md:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
                    <BankForm
                        action={update.url({ unitOwner: unitOwner.id })}
                        bank={unitOwner.bank}
                        onSaved={onClose}
                    />
                    <section
                        aria-labelledby="bank-history-heading"
                        className="min-h-64 rounded-lg border bg-muted/20 md:relative"
                    >
                        <div className="flex h-full flex-col md:absolute md:inset-0">
                            <h3
                                id="bank-history-heading"
                                className="shrink-0 border-b px-4 py-3 text-sm font-medium"
                            >
                                Change history
                            </h3>
                            <div className="max-h-80 min-h-0 flex-1 overflow-y-auto p-4 md:max-h-none">
                                <BankHistory history={unitOwner.bankHistory} />
                            </div>
                        </div>
                    </section>
                </div>
            </DialogContent>
        </Dialog>
    );
}
