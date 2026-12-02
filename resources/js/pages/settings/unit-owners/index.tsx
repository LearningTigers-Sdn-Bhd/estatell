import { Head, router } from '@inertiajs/react';
import { ChevronDown, MoreHorizontal, Plus, Users } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { formatDate } from '@/components/pms/date-text';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    AddUnitForm,
    EndOwnershipForm,
} from '@/components/pms/unit-owners/ownership-forms';
import {
    ArchiveUnitOwnerDialog,
    SignInMessageDialog,
} from '@/components/pms/unit-owners/unit-owner-dialogs';
import { UnitOwnerForm } from '@/components/pms/unit-owners/unit-owner-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { profile } from '@/routes/settings';
import { index } from '@/routes/settings/unit-owners';
import { update as updateAmounts } from '@/routes/settings/unit-owners/amounts';
import { reset, resend } from '@/routes/settings/unit-owners/login';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;
type Unit = App.Data.UnitOwners.UnitOwnerUnitData;
type Overlay =
    | { kind: 'edit'; unitOwner: UnitOwner | null }
    | { kind: 'add-unit' | 'archive' | 'message'; unitOwner: UnitOwner }
    | { kind: 'end'; unitOwner: UnitOwner; unit: Unit };

export default function UnitOwnersIndex({
    owners,
    rooms,
    showAmounts,
    today,
}: {
    owners: UnitOwner[];
    rooms: App.Data.UnitOwners.UnitOwnerRoomOptionData[];
    showAmounts: boolean;
    today: string;
}) {
    const [overlay, setOverlay] = useState<Overlay | null>(null);
    const [pendingAmounts, setPendingAmounts] = useState<boolean | null>(null);
    const [resending, setResending] = useState<number | null>(null);
    const close = () => setOverlay(null);
    const add = (
        <Button onClick={() => setOverlay({ kind: 'edit', unitOwner: null })}>
            <Plus data-icon="inline-start" />
            Add unit owner
        </Button>
    );

    function saveAmounts(visible: boolean) {
        setPendingAmounts(visible);
        router.put(
            updateAmounts.url(),
            { show_amounts: visible },
            {
                only: ['showAmounts'],
                preserveScroll: true,
                onFinish: () => setPendingAmounts(null),
            },
        );
    }

    function resendInvitation(unitOwner: UnitOwner) {
        setResending(unitOwner.id);
        router.post(
            resend.url({ unitOwner: unitOwner.id }),
            {},
            {
                only: ['owners'],
                preserveScroll: true,
                onFinish: () => setResending(null),
            },
        );
    }

    function resetPassword(unitOwner: UnitOwner) {
        setResending(unitOwner.id);
        router.post(
            reset.url({ unitOwner: unitOwner.id }),
            {},
            {
                only: ['owners'],
                preserveScroll: true,
                onFinish: () => setResending(null),
            },
        );
    }

    return (
        <div className="flex flex-1 flex-col gap-4 p-4">
            <Head title="Unit owners" />
            <PageHeader
                title="Unit owners"
                description="People who own units you run. Each gets a read-only portal login for their own units."
                actions={owners.length > 0 ? add : undefined}
            />
            <div className="flex items-center justify-between gap-4 rounded-lg border bg-card px-4 py-3">
                <div className="flex flex-col gap-1">
                    <label
                        htmlFor="unit-owner-show-amounts"
                        className="text-sm font-medium"
                    >
                        Show room amounts to unit owners
                    </label>
                    <p
                        id="unit-owner-amounts-description"
                        className="text-sm text-muted-foreground"
                    >
                        Room revenue before tax and fees. Not a payout.
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    {pendingAmounts !== null && (
                        <Spinner aria-label="Saving amounts visibility" />
                    )}
                    <Switch
                        id="unit-owner-show-amounts"
                        aria-describedby="unit-owner-amounts-description"
                        checked={pendingAmounts ?? showAmounts}
                        disabled={pendingAmounts !== null}
                        onCheckedChange={saveAmounts}
                    />
                </div>
            </div>
            {owners.length === 0 ? (
                <EmptyState
                    icon={Users}
                    title="No unit owners yet"
                    description="Add the people who own the units you run."
                    action={add}
                />
            ) : (
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Owner</TableHead>
                                <TableHead>Units</TableHead>
                                <TableHead>Portal login</TableHead>
                                <TableHead>
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {owners.map((unitOwner) => (
                                <TableRow key={unitOwner.id}>
                                    <TableCell className="font-medium">
                                        {unitOwner.name}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1.5">
                                            {unitOwner.units.length === 0 && (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                            {unitOwner.units.map((unit) =>
                                                unit.endsOn ? (
                                                    <Badge
                                                        key={unit.contractId}
                                                        variant="secondary"
                                                        className="tabular-nums"
                                                    >
                                                        {unit.roomNumber} ·
                                                        until{' '}
                                                        {formatDate(
                                                            unit.endsOn,
                                                        )}
                                                    </Badge>
                                                ) : (
                                                    <DropdownMenu
                                                        key={unit.contractId}
                                                    >
                                                        <DropdownMenuTrigger
                                                            render={
                                                                <Button
                                                                    size="xs"
                                                                    variant="outline"
                                                                    className="tabular-nums"
                                                                    title={`Owned since ${formatDate(unit.startsOn)}`}
                                                                />
                                                            }
                                                        >
                                                            {unit.roomNumber}
                                                            <ChevronDown data-icon="inline-end" />
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="start">
                                                            <DropdownMenuItem
                                                                disabled
                                                                className="tabular-nums"
                                                            >
                                                                Owned since{' '}
                                                                {formatDate(
                                                                    unit.startsOn,
                                                                )}
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    setOverlay({
                                                                        kind: 'end',
                                                                        unitOwner,
                                                                        unit,
                                                                    })
                                                                }
                                                            >
                                                                End ownership
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                ),
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {unitOwner.loginStatus ? (
                                            <div className="flex flex-wrap items-center gap-2 text-muted-foreground">
                                                {unitOwner.loginEmail}
                                                <StatusBadge
                                                    status={
                                                        unitOwner.loginStatus
                                                    }
                                                />
                                            </div>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                None
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger
                                                render={
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Actions for ${unitOwner.name}`}
                                                    />
                                                }
                                            >
                                                {resending === unitOwner.id ? (
                                                    <Spinner />
                                                ) : (
                                                    <MoreHorizontal />
                                                )}
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        setOverlay({
                                                            kind: 'edit',
                                                            unitOwner,
                                                        })
                                                    }
                                                >
                                                    Edit
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        setOverlay({
                                                            kind: 'add-unit',
                                                            unitOwner,
                                                        })
                                                    }
                                                >
                                                    Add unit
                                                </DropdownMenuItem>
                                                {unitOwner.canCopyMessage && (
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            setOverlay({
                                                                kind: 'message',
                                                                unitOwner,
                                                            })
                                                        }
                                                    >
                                                        Copy sign-in message
                                                    </DropdownMenuItem>
                                                )}
                                                {unitOwner.canResend && (
                                                    <DropdownMenuItem
                                                        disabled={
                                                            resending !== null
                                                        }
                                                        onClick={() =>
                                                            resendInvitation(
                                                                unitOwner,
                                                            )
                                                        }
                                                    >
                                                        Resend invitation
                                                    </DropdownMenuItem>
                                                )}
                                                {unitOwner.canReset && (
                                                    <DropdownMenuItem
                                                        disabled={
                                                            resending !== null
                                                        }
                                                        onClick={() =>
                                                            resetPassword(
                                                                unitOwner,
                                                            )
                                                        }
                                                    >
                                                        Reset temp password
                                                    </DropdownMenuItem>
                                                )}
                                                <DropdownMenuItem
                                                    variant="destructive"
                                                    onClick={() =>
                                                        setOverlay({
                                                            kind: 'archive',
                                                            unitOwner,
                                                        })
                                                    }
                                                >
                                                    Archive
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
            {overlay?.kind === 'edit' && (
                <UnitOwnerForm unitOwner={overlay.unitOwner} onClose={close} />
            )}
            {overlay?.kind === 'add-unit' && (
                <AddUnitForm
                    unitOwner={overlay.unitOwner}
                    rooms={rooms}
                    today={today}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'end' && (
                <EndOwnershipForm
                    unitOwner={overlay.unitOwner}
                    unit={overlay.unit}
                    today={today}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'archive' && (
                <ArchiveUnitOwnerDialog
                    unitOwner={overlay.unitOwner}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'message' && (
                <SignInMessageDialog
                    unitOwnerId={overlay.unitOwner.id}
                    onClose={close}
                />
            )}
        </div>
    );
}

UnitOwnersIndex.layout = {
    breadcrumbs: [
        { title: 'Settings', href: profile() },
        { title: 'Unit owners', href: index() },
    ],
};
