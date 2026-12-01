import { Head, useForm } from '@inertiajs/react';
import { Plus, Users } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { FormOverlay } from '@/components/pms/form-overlay';
import { PageHeader } from '@/components/pms/page-header';
import { PhoneInput } from '@/components/pms/phone-input';
import {
    TransportationSettingsTabs,
    transportationSettingsTabs,
} from '@/components/pms/settings/transportation-settings-tabs';
import { useAvailableSwitch } from '@/components/pms/settings/use-available-switch';
import { DeleteConfirmDialog } from '@/components/pms/settings/delete-confirm-dialog';
import { RowActionsMenu } from '@/components/pms/settings/row-actions-menu';
import { withTabCrumb } from '@/components/pms/tab-links';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { transportation } from '@/routes/settings';
import { destroy, store, update } from '@/routes/settings/transportation/crew';

type CrewMember = App.Data.Transportation.TransportCrewMemberData;

/** The full row, so the update route can save it with a new `active`. */
function crewMemberValues(member: CrewMember) {
    return {
        name: member.name,
        phone: member.phone ?? '',
        works_for: member.worksFor ?? '',
    };
}

function CrewMemberDialog({
    open,
    onOpenChange,
    member,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    member: CrewMember | null;
}) {
    const form = useForm(
        member === null
            ? { name: '', phone: '', works_for: '' }
            : crewMemberValues(member),
    );

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (member === null) {
            form.post(store.url(), options);
        } else {
            form.put(update.url({ crewMember: member.id }), options);
        }
    };

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open={open}
            onOpenChange={onOpenChange}
            title={member === null ? 'Add crew member' : `Edit ${member.name}`}
            errors={form.errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel={member === null ? 'Add crew member' : 'Save'}
            processing={form.processing}
        >
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="crew-name">Name</FieldLabel>
                <Input
                    id="crew-name"
                    maxLength={60}
                    placeholder="e.g. Din"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!form.errors.name}
                    autoFocus
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.phone}>
                <FieldLabel htmlFor="crew-phone">Phone (optional)</FieldLabel>
                <PhoneInput
                    id="crew-phone"
                    value={form.data.phone}
                    onChange={(value) => form.setData('phone', value)}
                    invalid={!!form.errors.phone}
                />
                <FieldError>{form.errors.phone}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.works_for}>
                <FieldLabel htmlFor="crew-works-for">
                    Works for (optional)
                </FieldLabel>
                <Input
                    id="crew-works-for"
                    maxLength={60}
                    placeholder="e.g. Kinabatangan Tours"
                    value={form.data.works_for}
                    onChange={(event) =>
                        form.setData('works_for', event.target.value)
                    }
                    aria-invalid={!!form.errors.works_for}
                />
                <FieldDescription>
                    The company this person works for. Leave empty for your own
                    staff.
                </FieldDescription>
                <FieldError>{form.errors.works_for}</FieldError>
            </Field>
        </FormOverlay>
    );
}

export default function TransportCrewPage({ crew }: { crew: CrewMember[] }) {
    const [deleting, setDeleting] = useState<CrewMember | null>(null);
    const [dialog, setDialog] = useState<{
        open: boolean;
        member: CrewMember | null;
    }>({ open: false, member: null });
    const { togglingIds, toggle } = useAvailableSwitch<CrewMember>('crew');

    return (
        <>
            <Head title="Crew" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Transportation"
                    description="One list of skippers, boat crew and drivers. A person can drive in the morning and crew a boat in the afternoon."
                />

                <TransportationSettingsTabs activeTab="crew">
                    <section className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-4">
                            <h2 className="text-base font-medium">Crew</h2>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setDialog({ open: true, member: null })
                                }
                            >
                                <Plus data-icon="inline-start" />
                                Add crew member
                            </Button>
                        </div>

                        <div className="overflow-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-28">
                                            Available
                                        </TableHead>
                                        <TableHead>Name</TableHead>
                                        <TableHead>Phone</TableHead>
                                        <TableHead>Works for</TableHead>
                                        <TableHead className="w-12">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {crew.length === 0 && (
                                        <TableRow className="hover:bg-transparent">
                                            <TableCell colSpan={5}>
                                                <EmptyState
                                                    icon={Users}
                                                    title="No crew yet."
                                                    description="Add the skippers, crew and drivers, so each run can name who is on it."
                                                />
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {crew.map((member) => (
                                        <TableRow
                                            key={member.id}
                                            className={
                                                member.active
                                                    ? undefined
                                                    : 'text-muted-foreground'
                                            }
                                        >
                                            <TableCell>
                                                <Switch
                                                    size="sm"
                                                    checked={member.active}
                                                    disabled={togglingIds.has(
                                                        member.id,
                                                    )}
                                                    aria-label={`Make ${member.name} ${member.active ? 'unavailable' : 'available'}`}
                                                    onCheckedChange={(active) =>
                                                        toggle(
                                                            member,
                                                            active,
                                                            update.url({
                                                                crewMember:
                                                                    member.id,
                                                            }),
                                                            crewMemberValues(
                                                                member,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {member.name}
                                            </TableCell>
                                            <TableCell>
                                                {member.phone ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {member.worksFor ?? 'Own staff'}
                                            </TableCell>
                                            <TableCell>
                                                <RowActionsMenu
                                                    name={member.name}
                                                    onEdit={() =>
                                                        setDialog({
                                                            open: true,
                                                            member,
                                                        })
                                                    }
                                                    onDelete={() =>
                                                        setDeleting(member)
                                                    }
                                                    deleteBlockedReason={
                                                        member.upcomingTrips > 0
                                                            ? ((n: number) =>
                                                                  `On ${n} upcoming ${n === 1 ? 'trip' : 'trips'}. Take them off first, or turn them off.`)(
                                                                  member.upcomingTrips,
                                                              )
                                                            : null
                                                    }
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </section>
                </TransportationSettingsTabs>
            </div>

            <CrewMemberDialog
                key={`${dialog.member?.id ?? 'new'}-${dialog.open}`}
                open={dialog.open}
                onOpenChange={(open) =>
                    setDialog((current) => ({ ...current, open }))
                }
                member={dialog.member}
            />

            <DeleteConfirmDialog
                form={
                    deleting ? destroy.form({ crewMember: deleting.id }) : null
                }
                onClose={() => setDeleting(null)}
                title={`Delete ${deleting?.name ?? ''}?`}
                description="It leaves this list, the pick lists and the default crew of every departure. Past trips keep the name."
                submitLabel="Delete crew member"
            />
        </>
    );
}

TransportCrewPage.layout = () => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Transportation', href: transportation() }],
        transportationSettingsTabs(),
        'crew',
    ),
});
