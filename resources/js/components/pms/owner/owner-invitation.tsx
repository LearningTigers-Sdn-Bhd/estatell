import { Form } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { accept, decline } from '@/routes/owner/links';

export function OwnerInvitation({
    invitation,
}: {
    invitation: App.Data.UnitOwners.OwnerInvitationData;
}) {
    const actions = [
        { label: 'Decline', form: decline.form, icon: X, variant: 'outline' },
        { label: 'Accept', form: accept.form, icon: Check, variant: 'default' },
    ] as const;

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card p-3">
            <div className="flex min-w-0 flex-col gap-1">
                <span className="truncate font-medium">
                    {invitation.propertyName}
                </span>
                <span className="truncate text-sm text-muted-foreground">
                    {invitation.unitOwnerName}
                </span>
            </div>
            <div className="flex gap-2">
                {actions.map(({ label, form, icon: Icon, variant }) => (
                    <Form
                        key={label}
                        {...form(invitation.linkId)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant={variant}
                                size="sm"
                                aria-label={`${label} invitation from ${invitation.propertyName}`}
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                {processing ? (
                                    <Spinner data-icon="inline-start" />
                                ) : (
                                    <Icon data-icon="inline-start" />
                                )}
                                {label}
                            </Button>
                        )}
                    </Form>
                ))}
            </div>
        </li>
    );
}
