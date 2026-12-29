import { Form, Head, Link } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronRight,
    Ellipsis,
    ExternalLink,
    Network,
    Plus,
    Settings,
    X,
} from 'lucide-react';
import { Fragment, useState } from 'react';
import PropertyGroupController from '@/actions/App/Http/Controllers/Admin/PropertyGroupController';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { AddPropertyDialog } from '@/components/pms/property-groups/add-property-dialog';
import { GroupSettingsSheet } from '@/components/pms/property-groups/group-settings-sheet';
import { PropertyGroupDialog } from '@/components/pms/property-groups/property-group-dialog';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes/admin';
import { show } from '@/routes/admin/properties';
import { index } from '@/routes/admin/property-groups';

type Group = App.Data.Platform.PropertyGroupData;
type GroupProperty = Group['properties'][number];

const COLUMNS = 6;

function RemovePropertyDialog({
    group,
    property,
    onClose,
}: {
    group: Group;
    property: GroupProperty;
    onClose: () => void;
}) {
    return (
        <AlertDialog open onOpenChange={(open) => !open && onClose()}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Remove {property.name} from {group.name}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        Staff can no longer be given access between this
                        property and the rest of the group. The property and its
                        data stay as they are.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...PropertyGroupController.removeProperty.form({
                        propertyGroup: group.id,
                        property: property.code,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                >
                    {({ processing }) => (
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                {processing && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Remove from group
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}

function PropertyRow({
    property,
    onRemove,
}: {
    property: GroupProperty;
    onRemove: () => void;
}) {
    const href = show.url({ property: property.code });

    return (
        <TableRow>
            <TableCell className="ps-8">
                <Link
                    href={href}
                    className="underline-offset-2 hover:underline"
                >
                    {property.name}
                </Link>
            </TableCell>
            <TableCell className="text-muted-foreground tabular-nums">
                {property.code}
            </TableCell>
            <TableCell className="text-muted-foreground">
                {property.city ?? '—'}
            </TableCell>
            <TableCell>
                <StatusBadge status={property.status} />
            </TableCell>
            <TableCell />
            <TableCell className="text-right">
                <DropdownMenu>
                    <DropdownMenuTrigger
                        render={<Button variant="ghost" size="icon-sm" />}
                        aria-label={`Actions for ${property.name}`}
                    >
                        <Ellipsis />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-48">
                        <DropdownMenuItem render={<Link href={href} />}>
                            <ExternalLink />
                            Open property
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            variant="destructive"
                            onClick={onRemove}
                        >
                            <X />
                            Remove from group
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </TableCell>
        </TableRow>
    );
}

function GroupRows({
    group,
    collapsed,
    onToggle,
    onAdd,
    onSettings,
    onRemove,
}: {
    group: Group;
    collapsed: boolean;
    onToggle: () => void;
    onAdd: () => void;
    onSettings: () => void;
    onRemove: (property: GroupProperty) => void;
}) {
    return (
        <Fragment>
            <TableRow className="bg-muted/50 hover:bg-muted/50">
                <TableCell colSpan={4}>
                    <button
                        type="button"
                        className="flex items-center gap-2 text-left font-medium"
                        aria-expanded={!collapsed}
                        onClick={onToggle}
                    >
                        {collapsed ? (
                            <ChevronRight className="size-4" />
                        ) : (
                            <ChevronDown className="size-4" />
                        )}
                        {group.name}
                        <span className="font-normal text-muted-foreground">
                            · {group.properties.length}
                        </span>
                    </button>
                </TableCell>
                <TableCell>
                    <StatusBadge
                        status={
                            group.shareGuestProfiles
                                ? { value: 'on', label: 'On', tone: 'success' }
                                : {
                                      value: 'off',
                                      label: 'Off',
                                      tone: 'neutral',
                                  }
                        }
                    />
                </TableCell>
                <TableCell className="text-right">
                    <DropdownMenu>
                        <DropdownMenuTrigger
                            render={<Button variant="ghost" size="icon-sm" />}
                            aria-label={`Actions for ${group.name}`}
                        >
                            <Ellipsis />
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-48">
                            <DropdownMenuItem onClick={onAdd}>
                                <Plus />
                                Add property
                            </DropdownMenuItem>
                            <DropdownMenuItem onClick={onSettings}>
                                <Settings />
                                Group settings
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </TableCell>
            </TableRow>
            {!collapsed &&
                group.properties.map((property) => (
                    <PropertyRow
                        key={property.code}
                        property={property}
                        onRemove={() => onRemove(property)}
                    />
                ))}
            {!collapsed && group.properties.length === 0 && (
                <TableRow className="hover:bg-transparent">
                    <TableCell
                        colSpan={COLUMNS}
                        className="ps-8 text-muted-foreground"
                    >
                        No properties yet.
                    </TableCell>
                </TableRow>
            )}
        </Fragment>
    );
}

export default function PropertyGroupsIndex({
    groups,
    ungrouped,
}: {
    groups: Group[];
    ungrouped: EnumOption[];
}) {
    const [creating, setCreating] = useState(false);
    const [collapsed, setCollapsed] = useState<Set<number>>(new Set());
    // The overlay keeps its group while it closes, so the exit animation keeps its text.
    const [overlay, setOverlay] = useState<{
        kind: 'add' | 'settings';
        group: Group;
        open: boolean;
    } | null>(null);
    const [removing, setRemoving] = useState<{
        group: Group;
        property: GroupProperty;
    } | null>(null);
    const closeOverlay = (open: boolean) =>
        !open && setOverlay((current) => current && { ...current, open });
    const toggle = (groupId: number) =>
        setCollapsed((current) => {
            const next = new Set(current);

            if (!next.delete(groupId)) {
                next.add(groupId);
            }

            return next;
        });

    return (
        <>
            <Head title="Property groups" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Property groups"
                    description="Properties run by one business. A manager of the group can give staff access to the group's other properties in Settings › Staff. Nobody gets access by being in a group alone."
                    actions={
                        <Button onClick={() => setCreating(true)}>
                            <Plus data-icon="inline-start" />
                            New group
                        </Button>
                    }
                />

                {groups.length === 0 ? (
                    <EmptyState
                        icon={Network}
                        title="No property groups yet"
                        description="Create a group for a business that runs more than one property, then add its properties."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Code</TableHead>
                                    <TableHead>City</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Guest sharing</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {groups.map((group) => (
                                    <GroupRows
                                        key={group.id}
                                        group={group}
                                        collapsed={collapsed.has(group.id)}
                                        onToggle={() => toggle(group.id)}
                                        onAdd={() =>
                                            setOverlay({
                                                kind: 'add',
                                                group,
                                                open: true,
                                            })
                                        }
                                        onSettings={() =>
                                            setOverlay({
                                                kind: 'settings',
                                                group,
                                                open: true,
                                            })
                                        }
                                        onRemove={(property) =>
                                            setRemoving({ group, property })
                                        }
                                    />
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>

            <PropertyGroupDialog open={creating} onOpenChange={setCreating} />
            {overlay?.kind === 'add' && (
                <AddPropertyDialog
                    open={overlay.open}
                    onOpenChange={closeOverlay}
                    group={overlay.group}
                    ungrouped={ungrouped}
                />
            )}
            {overlay?.kind === 'settings' && (
                <GroupSettingsSheet
                    open={overlay.open}
                    onOpenChange={closeOverlay}
                    group={overlay.group}
                />
            )}
            {removing && (
                <RemovePropertyDialog
                    {...removing}
                    onClose={() => setRemoving(null)}
                />
            )}
        </>
    );
}

PropertyGroupsIndex.layout = {
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'Property groups', href: index() },
    ],
};
