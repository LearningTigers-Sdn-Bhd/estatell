import { router } from '@inertiajs/react';
import {
    Bell,
    BellOff,
    CalendarDays,
    CalendarSync,
    Ellipsis,
    Pencil,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { formatDate } from '@/components/pms/date-text';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';

/**
 * One calendar with its number of dates in the year. Pressing the card shows only its dates; the menu edits it. For a
 * property, a shared calendar has a switch that puts it on its rate calendar or hides it.
 */
export function MarketCalendarCard({
    calendar,
    forProperty,
    canEdit,
    pressed,
    onPress,
    onShow,
    onEdit,
    onDelete,
}: {
    calendar: App.Data.Rates.MarketCalendarData;
    forProperty: boolean;
    /** Shows the menu. A property cannot change a shared calendar. */
    canEdit: boolean;
    pressed: boolean;
    onPress: () => void;
    /** The address that saves the switch. Without it the switch is read only. */
    onShow?: (id: number) => string;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const Icon = calendar.synced ? CalendarSync : CalendarDays;
    const reminds = calendar.remindsHotels && calendar.shown;
    const [saving, setSaving] = useState(false);

    return (
        <Card
            size="sm"
            className={cn(
                'relative transition-colors hover:bg-muted/50',
                pressed && 'ring-2 ring-primary',
            )}
        >
            <CardContent className="flex h-full flex-col gap-3">
                <div className="flex items-center justify-between gap-2">
                    <span
                        aria-hidden
                        className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/5 text-primary"
                    >
                        <Icon className="size-4" />
                    </span>
                    {canEdit && (
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                render={
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        className="z-10"
                                        aria-label={`Actions for ${calendar.name}`}
                                    />
                                }
                            >
                                <Ellipsis />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem onClick={onEdit}>
                                    <Pencil />
                                    Edit
                                </DropdownMenuItem>
                                {calendar.deletable && (
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onClick={onDelete}
                                    >
                                        <Trash2 />
                                        Delete
                                    </DropdownMenuItem>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
                <button
                    type="button"
                    aria-pressed={pressed}
                    onClick={onPress}
                    className="text-left font-medium outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:ring-3 focus-visible:after:ring-ring/50 focus-visible:after:ring-inset"
                >
                    {calendar.name}
                </button>
                <div className="flex flex-col gap-1 text-xs text-muted-foreground">
                    <span className="tabular-nums">
                        {calendar.datesCount}{' '}
                        {calendar.datesCount === 1 ? 'date' : 'dates'}
                    </span>
                    <span>
                        {!calendar.synced
                            ? forProperty && !calendar.ownedByProperty
                                ? calendar.takesDates
                                    ? 'From Estatell and your own dates'
                                    : 'From Estatell'
                                : 'Added manually'
                            : calendar.syncedAt
                              ? `Updated ${formatDate(calendar.syncedAt)}`
                              : 'Waiting for the first update'}
                    </span>
                </div>
                <div className="mt-auto flex flex-col gap-3 border-t pt-3 text-xs">
                    {forProperty && !calendar.ownedByProperty && (
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-muted-foreground">
                                Show on rate calendar
                            </span>
                            <Switch
                                size="sm"
                                className="z-10"
                                aria-label={`Show ${calendar.name} on the rate calendar`}
                                checked={calendar.shown}
                                disabled={!onShow || saving}
                                onCheckedChange={(shown) =>
                                    onShow &&
                                    router.put(
                                        onShow(calendar.id),
                                        { shown },
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                            onStart: () => setSaving(true),
                                            onFinish: () => setSaving(false),
                                        },
                                    )
                                }
                            />
                        </div>
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-muted-foreground">Reminders</span>
                        <StatusBadge
                            icon={reminds ? Bell : BellOff}
                            status={
                                reminds
                                    ? {
                                          value: 'on',
                                          label: 'On',
                                          tone: 'success',
                                      }
                                    : {
                                          value: 'off',
                                          label: 'Off',
                                          tone: 'neutral',
                                      }
                            }
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
