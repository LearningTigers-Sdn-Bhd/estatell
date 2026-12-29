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
                        property and the rest of the group. Its guests are
                        unlinked from the group's guests and keep their details.
                        Adding the property again does not link them again.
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

type PropertyProps = {
    property: GroupProperty;
    onRemove: () => void;
};

type GroupProps = {
    group: Group;
    collapsed: boolean;
    onToggle: () => void;
    onAdd: () => void;
    onSettings: () => void;
    onRemove: (property: GroupProperty) => void;
};

function PropertyMenu({ property, onRemove }: PropertyProps) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={<Button variant="ghost" size="icon-sm" />}
                aria-label={`Actions for ${property.name}`}
            >
                <Ellipsis />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-48">
                <DropdownMenuItem
                    render={
                        <Link href={show.url({ property: property.code })} />
                    }
                >
                    <ExternalLink />
                    Open property
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem variant="destructive" onClick={onRemove}>
                    <X />
                    Remove from group
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function GroupMenu({
    group,
    onAdd,
    onSettings,
}: Pick<GroupProps, 'group' | 'onAdd' | 'onSettings'>) {
    return (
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
    );
}

function SharingBadge({ on }: { on: boolean }) {
    return (
        <StatusBadge
            status={
                on
                    ? { value: 'on', label: 'On', tone: 'success' }
                    : {
                          value: 'off',
                          label: 'Off',
                          tone: 'neutral',
                      }
            }
        />
    );
}

function CollapseIcon({ collapsed }: { collapsed: boolean }) {
    const Icon = collapsed ? ChevronRight : ChevronDown;

    return <Icon aria-hidden className="size-4 shrink-0" />;
}

function PropertyRow({ property, onRemove }: PropertyProps) {
    return (
        <TableRow>
            <TableCell className="ps-8">
                <Link
                    href={show.url({ property: property.code })}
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
                <PropertyMenu property={property} onRemove={onRemove} />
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
}: GroupProps) {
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
                        <CollapseIcon collapsed={collapsed} />
                        {group.name}
                        <span className="font-normal text-muted-foreground">
                            · {group.properties.length}
                        </span>
                    </button>
                </TableCell>
                <TableCell>
                    <SharingBadge on={group.shareGuestProfiles} />
                </TableCell>
                <TableCell className="text-right">
                    <GroupMenu
                        group={group}
                        onAdd={onAdd}
                        onSettings={onSettings}
                    />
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

/** A group on phones and tablets: the same parts as its table rows, stacked. */
function GroupCard({
    group,
    collapsed,
    onToggle,
    onAdd,
    onSettings,
    onRemove,
}: GroupProps) {
    return (
        <li className="overflow-hidden rounded-xl border bg-card">
            <div className="flex items-start justify-between gap-2 bg-muted/50 p-3">
                <div className="flex min-w-0 flex-col gap-2">
                    <button
                        type="button"
                        className="flex min-w-0 items-center gap-2 text-left font-medium"
                        aria-expanded={!collapsed}
                        onClick={onToggle}
                    >
                        <CollapseIcon collapsed={collapsed} />
                        <span className="min-w-0 break-words">
                            {group.name}
                        </span>
                        <span className="shrink-0 font-normal text-muted-foreground">
                            · {group.properties.length}
                        </span>
                    </button>
                    <div className="flex items-center gap-2 ps-6 text-sm text-muted-foreground">
                        Guest sharing
                        <SharingBadge on={group.shareGuestProfiles} />
                    </div>
                </div>
                <GroupMenu
                    group={group}
                    onAdd={onAdd}
                    onSettings={onSettings}
                />
            </div>
            {!collapsed && group.properties.length > 0 && (
                <ul className="flex flex-col divide-y border-t">
                    {group.properties.map((property) => (
                        <li
                            key={property.code}
                            className="flex items-center justify-between gap-2 p-3 ps-9 text-sm"
                        >
                            <div className="flex min-w-0 flex-1 flex-col gap-1">
                                <Link
                                    href={show.url({ property: property.code })}
                                    className="break-words underline-offset-2 hover:underline"
                                >
                                    {property.name}
                                </Link>
                                <span className="text-muted-foreground tabular-nums">
                                    {[property.code, property.city]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </div>
                            <StatusBadge status={property.status} />
                            <PropertyMenu
                                property={property}
                                onRemove={() => onRemove(property)}
                            />
                        </li>
                    ))}
                </ul>
            )}
            {!collapsed && group.properties.length === 0 && (
                <p className="border-t p-3 ps-9 text-sm text-muted-foreground">
                    No properties yet.
                </p>
            )}
        </li>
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
    const groupProps = (group: Group): GroupProps => ({
        group,
        collapsed: collapsed.has(group.id),
        onToggle: () => toggle(group.id),
        onAdd: () => setOverlay({ kind: 'add', group, open: true }),
        onSettings: () => setOverlay({ kind: 'settings', group, open: true }),
        onRemove: (property) => setRemoving({ group, property }),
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
                    <>
                        <ul className="flex flex-col gap-4 lg:hidden">
                            {groups.map((group) => (
                                <GroupCard
                                    key={group.id}
                                    {...groupProps(group)}
                                />
                            ))}
                        </ul>
                        <div className="hidden overflow-x-auto rounded-xl border lg:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-72 min-w-72">
                                            Name
                                        </TableHead>
                                        <TableHead>Code</TableHead>
                                        <TableHead>City</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="w-36 min-w-36">
                                            Guest sharing
                                        </TableHead>
                                        <TableHead className="w-12">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {groups.map((group) => (
                                        <GroupRows
                                            key={group.id}
                                            {...groupProps(group)}
                                        />
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </>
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
