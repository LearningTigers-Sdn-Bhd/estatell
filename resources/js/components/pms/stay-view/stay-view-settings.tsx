import {
    ChevronsDownUp,
    ChevronsUpDown,
    PanelBottom,
    PanelTop,
    Rows2,
    Rows3,
    Rows4,
    Settings2,
    Sigma,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldLabel,
    FieldTitle,
} from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { LAYOUT_OPTIONS } from './row-label';
import type { OccupancyPosition, TimelineLayout } from './row-label';

type Option = { value: string; label: string };

/** The icon of each Layout choice: fewer, taller rows for Normal and more, shorter rows for Compact. */
const LAYOUT_ICONS: Record<TimelineLayout, LucideIcon> = {
    normal: Rows3,
    compact: Rows4,
};

/** The icon of each Occupancy rows choice: one row, two rows, or all three. */
const ROWS_ICONS: Record<App.Enums.TimelineOccupancyRows, LucideIcon> = {
    total: Sigma,
    split: Rows2,
    both: Rows3,
};

/** The icon of each Occupancy position choice. */
const POSITION_ICONS: Record<OccupancyPosition, LucideIcon> = {
    top: PanelTop,
    bottom: PanelBottom,
};

/**
 * The Timeline's Settings button and Sheet. Occupancy rows (only when the property sells rooms and beds), Occupancy
 * position and Default prices from come first and are saved for the property; staff without `settings.manage` see them
 * disabled. The rest are remembered in this browser: Layout, Show
 * room status, Show rates with Prices from (the plan for this visit) and Edit rates in the same card, Show activities
 * & facilities, and Collapse all / Expand all. They change how the grid looks, never which rooms show, so none is a
 * filter. Changes apply as they are made. Group by and Cell value are menus in the toolbar (`view-menus.tsx`).
 * See docs/18-front-desk/03-stay-view.md#timeline-settings.
 */
export function StayViewSettings({
    layout,
    onLayoutChange,
    occupancyRows,
    occupancyRowsOptions,
    onOccupancyRowsChange,
    occupancyPosition,
    occupancyPositionOptions,
    onOccupancyPositionChange,
    defaultRatePlanId,
    onDefaultRatePlanChange,
    showRoomStatus,
    onShowRoomStatusChange,
    showRates,
    onShowRatesChange,
    planOptions,
    ratePlanIds,
    onRatePlanIdsChange,
    ratesHint,
    editRates,
    onEditRatesChange,
    showFacilities,
    onShowFacilitiesChange,
    onFoldAll,
}: {
    layout: TimelineLayout;
    onLayoutChange: (layout: TimelineLayout) => void;
    occupancyRows: App.Enums.TimelineOccupancyRows;
    /** Left out when the property does not sell both rooms and beds, so the choice does not show. */
    occupancyRowsOptions?: {
        value: App.Enums.TimelineOccupancyRows;
        label: string;
    }[];
    /** Left out without `settings.manage`. */
    onOccupancyRowsChange?: (rows: App.Enums.TimelineOccupancyRows) => void;
    occupancyPosition: OccupancyPosition;
    occupancyPositionOptions: { value: OccupancyPosition; label: string }[];
    /** Left out without `settings.manage`, so the property's choices show disabled. */
    onOccupancyPositionChange?: (position: OccupancyPosition) => void;
    /** The property's default plan, or '' for the first plan. */
    defaultRatePlanId: string;
    /** Left out without `settings.manage`. '' saves the first plan. */
    onDefaultRatePlanChange?: (ratePlanId: number | null) => void;
    showRoomStatus: boolean;
    onShowRoomStatusChange: (show: boolean) => void;
    showRates: boolean;
    onShowRatesChange: (show: boolean) => void;
    /** The rate plans the prices can show, and the one chosen for this visit. */
    planOptions: Option[];
    /** The picked plans, as option values. */
    ratePlanIds: string[];
    onRatePlanIdsChange: (ratePlanIds: string[]) => void;
    /** Why no price shows now, when that is so. */
    ratesHint?: string;
    editRates: boolean;
    /** Left out without `rates.manage`, so the switch does not show. */
    onEditRatesChange?: (edit: boolean) => void;
    showFacilities: boolean;
    /** Left out when the Facilities feature is off, so the switch does not show. */
    onShowFacilitiesChange?: (show: boolean) => void;
    /** Folds or opens every heading and row. */
    onFoldAll: (all: 'open' | 'folded') => void;
}) {
    return (
        <Sheet>
            <SheetTrigger
                render={
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label="Settings"
                        title="Settings"
                    />
                }
            >
                <Settings2 />
            </SheetTrigger>
            <SheetContent>
                <SheetHeader>
                    <SheetTitle>Timeline settings</SheetTitle>
                    <SheetDescription>
                        Choose how the timeline looks.
                    </SheetDescription>
                </SheetHeader>
                <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4">
                    {occupancyRowsOptions && (
                        <Field>
                            <Label>Occupancy rows</Label>
                            <ToggleGroup
                                variant="outline"
                                spacing={0}
                                className="w-full *:flex-1"
                                value={[occupancyRows]}
                                onValueChange={(value) =>
                                    value[0] &&
                                    onOccupancyRowsChange?.(
                                        value[0] as App.Enums.TimelineOccupancyRows,
                                    )
                                }
                                disabled={!onOccupancyRowsChange}
                                aria-label="Occupancy rows"
                            >
                                {occupancyRowsOptions.map((option) => {
                                    const Icon = ROWS_ICONS[option.value];

                                    return (
                                        <ToggleGroupItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            <Icon aria-hidden />
                                            {option.label}
                                        </ToggleGroupItem>
                                    );
                                })}
                            </ToggleGroup>
                            <FieldDescription>
                                Total counts every room and bed as one unit.
                                Split shows private rooms and shared dorms
                                apart. Both shows all three.
                            </FieldDescription>
                        </Field>
                    )}
                    <div className="flex flex-col gap-2">
                        <Label>Occupancy position</Label>
                        <ToggleGroup
                            variant="outline"
                            spacing={0}
                            className="w-full *:flex-1"
                            value={[occupancyPosition]}
                            onValueChange={(value) =>
                                value[0] &&
                                onOccupancyPositionChange?.(
                                    value[0] as OccupancyPosition,
                                )
                            }
                            disabled={!onOccupancyPositionChange}
                            aria-label="Occupancy position"
                        >
                            {occupancyPositionOptions.map((option) => {
                                const Icon = POSITION_ICONS[option.value];

                                return (
                                    <ToggleGroupItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        <Icon aria-hidden />
                                        {option.label}
                                    </ToggleGroupItem>
                                );
                            })}
                        </ToggleGroup>
                    </div>
                    {planOptions.length > 0 && (
                        <Field>
                            <FieldLabel htmlFor="stay-view-default-rate-plan">
                                Default prices from
                            </FieldLabel>
                            <SearchableSelect
                                id="stay-view-default-rate-plan"
                                className="w-full"
                                options={planOptions}
                                value={
                                    defaultRatePlanId || planOptions[0].value
                                }
                                onValueChange={(value) =>
                                    onDefaultRatePlanChange?.(
                                        value === planOptions[0].value
                                            ? null
                                            : Number(value),
                                    )
                                }
                                disabled={!onDefaultRatePlanChange}
                                clearable={false}
                            />
                            <FieldDescription>
                                The rate plan the prices show when the timeline
                                opens.
                            </FieldDescription>
                        </Field>
                    )}
                    {/* Phones and tablets always show Compact (`timelineSizes`). */}
                    <div className="flex flex-col gap-2 max-lg:hidden">
                        <Label>Layout</Label>
                        <ToggleGroup
                            variant="outline"
                            spacing={0}
                            className="w-full *:flex-1"
                            value={[layout]}
                            onValueChange={(value) =>
                                value[0] &&
                                onLayoutChange(value[0] as TimelineLayout)
                            }
                            aria-label="Layout"
                        >
                            {LAYOUT_OPTIONS.map((option) => {
                                const Icon = LAYOUT_ICONS[option.value];

                                return (
                                    <ToggleGroupItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        <Icon aria-hidden />
                                        {option.label}
                                    </ToggleGroupItem>
                                );
                            })}
                        </ToggleGroup>
                    </div>
                    <FieldLabel htmlFor="stay-view-show-room-status">
                        <Field orientation="horizontal">
                            <Switch
                                id="stay-view-show-room-status"
                                checked={showRoomStatus}
                                onCheckedChange={onShowRoomStatusChange}
                            />
                            <FieldContent>
                                <FieldTitle>Show room status</FieldTitle>
                                <FieldDescription>
                                    Show the housekeeping and do not disturb
                                    icons beside each room.
                                </FieldDescription>
                            </FieldContent>
                        </Field>
                    </FieldLabel>
                    <div className="flex flex-col rounded-lg border transition-colors has-data-checked:border-primary/30 has-data-checked:bg-primary/5 has-[[data-slot=switch]:focus-visible]:border-ring has-[[data-slot=switch]:focus-visible]:ring-3 has-[[data-slot=switch]:focus-visible]:ring-ring/50">
                        <FieldLabel
                            htmlFor="stay-view-show-rates"
                            className="w-full cursor-pointer items-start p-2.5 has-data-checked:bg-transparent dark:has-data-checked:bg-transparent"
                        >
                            <Switch
                                id="stay-view-show-rates"
                                checked={showRates}
                                onCheckedChange={onShowRatesChange}
                            />
                            <FieldContent>
                                <FieldTitle>Show rates</FieldTitle>
                                <FieldDescription>
                                    Show the nightly price for each room type
                                    under the dates.
                                </FieldDescription>
                            </FieldContent>
                        </FieldLabel>
                        {showRates && planOptions.length > 0 && (
                            <div className="flex flex-col gap-2 border-t border-primary/30 p-2.5">
                                {ratesHint && (
                                    <p className="text-sm">{ratesHint}</p>
                                )}
                                <Label htmlFor="stay-view-rate-plan">
                                    Rate plans
                                </Label>
                                <MultiCombobox
                                    id="stay-view-rate-plan"
                                    name="rate_plans"
                                    items={planOptions}
                                    value={ratePlanIds}
                                    onValueChange={(next) =>
                                        next.length > 0 &&
                                        onRatePlanIdsChange(next)
                                    }
                                    placeholder="Pick the rate plans"
                                    emptyLabel="No matching rate plans."
                                />
                                <p className="text-xs text-muted-foreground">
                                    With several plans, each gets its own row
                                    under the room type.
                                </p>
                                {onEditRatesChange && (
                                    <Field
                                        orientation="horizontal"
                                        className="pt-2"
                                    >
                                        <FieldContent>
                                            <FieldLabel htmlFor="stay-view-edit-rates">
                                                Edit rates
                                            </FieldLabel>
                                            <FieldDescription>
                                                Click a price to change it and
                                                its restrictions.
                                            </FieldDescription>
                                        </FieldContent>
                                        <Switch
                                            id="stay-view-edit-rates"
                                            checked={editRates}
                                            onCheckedChange={onEditRatesChange}
                                        />
                                    </Field>
                                )}
                            </div>
                        )}
                    </div>
                    {onShowFacilitiesChange && (
                        <FieldLabel htmlFor="stay-view-show-facilities">
                            <Field orientation="horizontal">
                                <Switch
                                    id="stay-view-show-facilities"
                                    checked={showFacilities}
                                    onCheckedChange={onShowFacilitiesChange}
                                />
                                <FieldContent>
                                    <FieldTitle>
                                        Show activities & facilities
                                    </FieldTitle>
                                    <FieldDescription>
                                        Show activities, halls and equipment
                                        under the rooms.
                                    </FieldDescription>
                                </FieldContent>
                            </Field>
                        </FieldLabel>
                    )}
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            className="flex-1"
                            onClick={() => onFoldAll('folded')}
                        >
                            <ChevronsDownUp aria-hidden />
                            Collapse all
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="flex-1"
                            onClick={() => onFoldAll('open')}
                        >
                            <ChevronsUpDown aria-hidden />
                            Expand all
                        </Button>
                    </div>
                </div>
                <SheetFooter className="border-t bg-muted/50">
                    <SheetClose
                        render={<Button type="button" className="w-full" />}
                    >
                        Done
                    </SheetClose>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
