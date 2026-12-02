import { ChevronsDownUp, ChevronsUpDown, Settings2 } from 'lucide-react';
import { EnumSelect } from '@/components/pms/enum-select';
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
import { CELL_VALUE_OPTIONS } from './cell-values';
import type { CellValue } from './cell-values';
import { GroupingToggle } from './grouping-toggle';

type Filters = App.Data.StayView.StayViewFiltersData;
type Option = { value: string; label: string };

/**
 * The Timeline's Settings button and Sheet: Group by, Cell value, Show rates with the rate plan, Show activities &
 * facilities, and Collapse all / Expand all.
 * They change how the grid looks, never which rooms show, so none is a filter. Changes apply as they are made and make
 * no request. Group by is saved with the Room View's choice and in the URL; the rest are saved in this browser.
 * See docs/18-front-desk/03-stay-view.md#timeline-settings.
 */
export function StayViewSettings({
    filters,
    onFiltersChange,
    groupingOptions,
    cellValue,
    onCellValueChange,
    showRates,
    onShowRatesChange,
    planOptions,
    ratePlanId,
    onRatePlanChange,
    showFacilities,
    onShowFacilitiesChange,
    onFoldAll,
}: {
    filters: Filters;
    onFiltersChange: (filters: Filters) => void;
    groupingOptions: Option[];
    cellValue: CellValue;
    onCellValueChange: (value: CellValue) => void;
    showRates: boolean;
    onShowRatesChange: (show: boolean) => void;
    /** The rate plans the prices can show, and the one chosen. */
    planOptions: Option[];
    ratePlanId: string;
    onRatePlanChange: (ratePlanId: number) => void;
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
                        Choose how the timeline looks. Saved in this browser.
                    </SheetDescription>
                </SheetHeader>
                <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4">
                    <div className="flex flex-col gap-2">
                        <Label>Group by</Label>
                        <GroupingToggle
                            filters={filters}
                            onFiltersChange={onFiltersChange}
                            groupingOptions={groupingOptions}
                            className="w-full *:flex-1"
                        />
                    </div>
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="stay-view-cell-value">Cell value</Label>
                        <EnumSelect
                            id="stay-view-cell-value"
                            className="w-full"
                            options={CELL_VALUE_OPTIONS}
                            value={cellValue}
                            onValueChange={(value) =>
                                onCellValueChange(value as CellValue)
                            }
                        />
                        <p className="text-sm text-muted-foreground">
                            Occupancy and Availability fold each row to its
                            count per night. Open a row to see its bars.
                        </p>
                    </div>
                    <FieldLabel htmlFor="stay-view-show-rates">
                        <Field orientation="horizontal">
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
                        </Field>
                    </FieldLabel>
                    {showRates && planOptions.length > 0 && (
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="stay-view-rate-plan">
                                Rate plan
                            </Label>
                            <EnumSelect
                                id="stay-view-rate-plan"
                                className="w-full"
                                options={planOptions}
                                value={ratePlanId}
                                onValueChange={(value) =>
                                    onRatePlanChange(Number(value))
                                }
                            />
                        </div>
                    )}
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
