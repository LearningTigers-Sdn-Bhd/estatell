import {
    Building2,
    ChevronDown,
    DoorOpen,
    MoreHorizontal,
    Plus,
    User,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { formatDate } from '@/components/pms/date-text';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;
type Unit = App.Data.UnitOwners.UnitOwnerUnitData;

const PREVIEW = 3;

type Detail = [label: string, value: string | null];

const capitalise = (value: string | null) =>
    value ? value.charAt(0).toUpperCase() + value.slice(1) : null;

function DetailList({ title, items }: { title?: string; items: Detail[] }) {
    const shown = items.filter(([, value]) => value);

    if (shown.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2">
            {title && (
                <h3 className="text-xs font-medium text-muted-foreground">
                    {title}
                </h3>
            )}
            <dl className="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))] gap-x-4 gap-y-2 text-sm">
                {shown.map(([label, value]) => (
                    <div
                        key={label}
                        className={cn(
                            'flex min-w-0 flex-col',
                            label.endsWith('ddress') && 'col-span-full',
                        )}
                    >
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="break-words">{value}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

/** What the owner gave the property: a person's own details, or a company's details and its person in charge. */
function OwnerDetails({ unitOwner }: { unitOwner: UnitOwner }) {
    if (unitOwner.kind === 'company') {
        return (
            <div className="flex flex-col gap-4">
                <DetailList
                    items={[
                        ['Registration no.', unitOwner.registrationNumber],
                        ['Company email', unitOwner.email],
                        ['Company address', unitOwner.address],
                    ]}
                />
                <DetailList
                    title="Person in charge"
                    items={[
                        ['Name', unitOwner.picName],
                        ['IC number', unitOwner.picIdentityNumber],
                        ['Gender', capitalise(unitOwner.picGender)],
                        ['Phone (WhatsApp)', unitOwner.picPhone],
                        ['Email', unitOwner.picEmail],
                    ]}
                />
            </div>
        );
    }

    return (
        <DetailList
            items={[
                ['IC number', unitOwner.identityNumber],
                ['Gender', capitalise(unitOwner.gender)],
                ['Phone (WhatsApp)', unitOwner.phone],
                ['Email', unitOwner.email],
                ['Address', unitOwner.address],
            ]}
        />
    );
}

/**
 * One unit owner as a collapsible row. Collapsed it shows the login and a count of units with the first few room
 * numbers; expanded it shows every unit as a tile, so an owner of ten units stays as tidy as an owner of one.
 */
export function UnitOwnerRow({
    unitOwner,
    today,
    menu,
    defaultOpen = false,
    onAddUnit,
    onEndUnit,
    onEditShare,
}: {
    unitOwner: UnitOwner;
    today: string;
    menu: ReactNode;
    defaultOpen?: boolean;
    onAddUnit: () => void;
    onEndUnit: (unit: Unit) => void;
    onEditShare: (unit: Unit) => void;
}) {
    const [open, setOpen] = useState(defaultOpen);
    const getInitials = useInitials();
    const isEnded = (unit: Unit) => unit.endsOn !== null && unit.endsOn < today;
    const units = [...unitOwner.units].sort(
        (a, b) =>
            Number(isEnded(a)) - Number(isEnded(b)) ||
            a.roomNumber.localeCompare(b.roomNumber, undefined, {
                numeric: true,
            }),
    );
    const current = units.filter((unit) => !isEnded(unit));
    const panelId = `unit-owner-${unitOwner.id}-units`;

    return (
        <li>
            <div className="flex items-center gap-1 px-2 py-1.5 transition-colors hover:bg-muted/30 sm:px-3">
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={panelId}
                    onClick={() => setOpen((value) => !value)}
                    className="flex min-w-0 flex-1 items-center gap-3 rounded-md px-1 py-2 text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                >
                    <span
                        aria-hidden
                        className="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary/10 text-sm font-semibold text-primary"
                    >
                        {getInitials(unitOwner.name)}
                    </span>
                    <span className="flex min-w-0 flex-1 flex-col gap-1 lg:grid lg:grid-cols-2 lg:items-center lg:gap-4">
                        <span className="flex min-w-0 items-center gap-2 lg:flex-col lg:items-start lg:gap-1">
                            <span className="max-w-full truncate font-heading font-semibold">
                                {unitOwner.name}
                            </span>
                            <Badge variant="outline" className="shrink-0">
                                {unitOwner.kind === 'company' ? (
                                    <Building2 data-icon="inline-start" />
                                ) : (
                                    <User data-icon="inline-start" />
                                )}
                                {unitOwner.kind === 'company'
                                    ? 'Company'
                                    : 'Individual'}
                            </Badge>
                        </span>
                        <span className="flex min-w-0 items-center gap-2 text-xs text-muted-foreground lg:flex-col lg:items-start lg:gap-1">
                            {unitOwner.loginStatus ? (
                                <>
                                    <span className="max-w-full truncate">
                                        {unitOwner.loginEmail}
                                    </span>
                                    <StatusBadge
                                        status={unitOwner.loginStatus}
                                    />
                                </>
                            ) : (
                                'No portal login'
                            )}
                        </span>
                    </span>
                    <span className="ml-auto hidden shrink-0 flex-wrap items-center gap-1.5 sm:flex lg:w-48">
                        <span className="mr-1 text-xs text-muted-foreground tabular-nums lg:w-full">
                            {current.length}{' '}
                            {current.length === 1 ? 'unit' : 'units'}
                        </span>
                        {current.slice(0, PREVIEW).map((unit) => (
                            <Badge
                                key={unit.contractId}
                                variant="outline"
                                className="tabular-nums"
                            >
                                {unit.roomNumber}
                            </Badge>
                        ))}
                        {current.length > PREVIEW && (
                            <Badge variant="secondary" className="tabular-nums">
                                +{current.length - PREVIEW}
                            </Badge>
                        )}
                    </span>
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground transition-transform',
                            open && 'rotate-180',
                        )}
                    />
                </button>
                {menu}
            </div>
            {open && (
                <div
                    id={panelId}
                    className="flex flex-col gap-3 border-t bg-muted/30 p-3"
                >
                    <OwnerDetails unitOwner={unitOwner} />
                    <ul
                        aria-label="Assigned units"
                        className="flex flex-wrap gap-2"
                    >
                        {units.map((unit) => {
                            const ended = isEnded(unit);

                            return (
                                <li
                                    key={unit.contractId}
                                    className={cn(
                                        'flex w-full min-w-0 flex-col gap-2 rounded-lg border bg-card px-3 py-2 sm:w-48',
                                        ended && 'bg-muted/40',
                                    )}
                                >
                                    <div className="flex items-center gap-3">
                                        <span className="flex size-7 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                            <DoorOpen
                                                aria-hidden
                                                className="size-4"
                                            />
                                        </span>
                                        <div className="flex min-w-0 flex-1 flex-col">
                                            <span
                                                className={cn(
                                                    'truncate font-heading text-base font-semibold tabular-nums',
                                                    ended &&
                                                        'text-muted-foreground',
                                                )}
                                            >
                                                {unit.roomNumber}
                                            </span>
                                            <span className="truncate text-xs text-muted-foreground">
                                                {unit.roomTypeName}
                                            </span>
                                        </div>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger
                                                render={
                                                    <Button
                                                        variant="ghost"
                                                        size="icon-xs"
                                                        aria-label={`Actions for unit ${unit.roomNumber}`}
                                                    />
                                                }
                                            >
                                                <MoreHorizontal />
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        onEditShare(unit)
                                                    }
                                                >
                                                    Edit share…
                                                </DropdownMenuItem>
                                                {!ended && (
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onClick={() =>
                                                            onEndUnit(unit)
                                                        }
                                                    >
                                                        End ownership…
                                                    </DropdownMenuItem>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>

                                    <span
                                        className={cn(
                                            'flex items-center gap-1.5 text-xs font-medium tabular-nums',
                                            ended
                                                ? 'text-muted-foreground'
                                                : unit.endsOn
                                                  ? 'text-warning'
                                                  : 'text-success',
                                        )}
                                    >
                                        <span
                                            aria-hidden
                                            className="size-1.5 shrink-0 rounded-full bg-current"
                                        />
                                        {ended
                                            ? `Ended ${formatDate(unit.endsOn!)}`
                                            : unit.endsOn
                                              ? `Ends ${formatDate(unit.endsOn)}`
                                              : `Owned since ${formatDate(unit.startsOn)}`}
                                        {' · '}
                                        {unit.sharePercent
                                            .replace(/\.00$/, '')
                                            .replace(/(\.\d)0$/, '$1')}
                                        %
                                    </span>
                                </li>
                            );
                        })}
                        <li className="w-full sm:w-48">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onAddUnit}
                                className="h-full min-h-10 w-full border-dashed"
                            >
                                <Plus aria-hidden /> Add unit
                            </Button>
                        </li>
                    </ul>
                </div>
            )}
        </li>
    );
}
