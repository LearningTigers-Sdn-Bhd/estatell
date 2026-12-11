import { usePage } from '@inertiajs/react';
import { Menu, Search } from 'lucide-react';
import { useRef, useState } from 'react';
import { allPropertiesArea } from '@/components/app-rail';
import { AreaMenu } from '@/components/area-flyout';
import type { FlyoutArea } from '@/components/area-flyout';
import { BusinessDateIndicator } from '@/components/business-date-indicator';
import { NightAuditSheet } from '@/components/pms/night-audit/night-audit-sheet';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { navIcon } from '@/lib/navigation';

/**
 * The staff menu on phones and upright tablets, where there is no rail: ☰ in the navbar opens a left sheet with Search
 * (the ⌘K palette, on phones only: the navbar has it from `md` up), one tab per area (the current area first selected),
 * that area's menu and the business date. Hidden from `lg` up.
 * See docs/design-system/09-app-shell.md.
 */
export function MobileAreaSheet({
    onSearch,
}: {
    /** Opens the ⌘K palette; Search shows at the top of the sheet when set. */
    onSearch?: () => void;
}) {
    const { navigation, groupSwitcher } = usePage().props;
    const [open, setOpen] = useState(false);
    const [auditOpen, setAuditOpen] = useState(false);
    // Set when the sheet opens, not from each page, so a visit that lands while the sheet slides shut does not switch tabs.
    const [tab, setTab] = useState<string | null>(null);
    const sheetRef = useRef<HTMLDivElement>(null);
    // The palette will not open over another dialog, so Search closes the sheet first and opens it once the sheet is gone.
    const searchAfterClose = useRef(false);

    if (!navigation || navigation.contexts.length === 0) {
        return null;
    }

    const allProperties = allPropertiesArea(groupSwitcher);
    const areas: FlyoutArea[] = [
        ...navigation.contexts,
        ...(groupSwitcher.length > 0 ? [allProperties] : []),
    ];
    const activeKey = navigation.active ?? areas[0].key;

    return (
        <>
            <Button
                variant="ghost"
                size="icon"
                aria-label="Open menu"
                className="-ml-1 lg:hidden"
                onClick={() => {
                    setTab(activeKey);
                    setOpen(true);
                }}
            >
                <Menu aria-hidden />
            </Button>
            <Sheet
                open={open}
                onOpenChange={setOpen}
                onOpenChangeComplete={(isOpen) => {
                    if (!isOpen && searchAfterClose.current) {
                        searchAfterClose.current = false;
                        onSearch?.();
                    }
                }}
            >
                <SheetContent
                    ref={sheetRef}
                    side="left"
                    className="gap-0"
                    // Focus the sheet, not the selected tab, so no focus ring shows on open. A keyboard open keeps the
                    // default (the first tab), so keyboard users land on the tabs.
                    initialFocus={(openType) =>
                        openType === 'keyboard' ? true : sheetRef.current
                    }
                >
                    <SheetHeader className="border-b">
                        <SheetTitle>Menu</SheetTitle>
                    </SheetHeader>
                    <Tabs
                        value={tab ?? activeKey}
                        onValueChange={(next) => setTab(next as string)}
                        className="min-h-0 flex-1 gap-0"
                    >
                        <div className="flex flex-col gap-2 border-b p-2">
                            {onSearch && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="w-full justify-start gap-2 font-normal text-muted-foreground md:hidden"
                                    onClick={() => {
                                        searchAfterClose.current = true;
                                        setOpen(false);
                                    }}
                                >
                                    <Search data-icon="inline-start" />
                                    Search…
                                </Button>
                            )}
                            <TabsList className="grid w-full grid-cols-4 gap-1 bg-transparent p-0 group-data-horizontal/tabs:h-auto">
                                {areas.map((area) => {
                                    const Icon = area.icon
                                        ? navIcon(area.icon)
                                        : undefined;

                                    return (
                                        <TabsTrigger
                                            key={area.key}
                                            value={area.key}
                                            className="h-auto min-w-0 flex-col gap-1 rounded-lg px-1 py-1.5 text-xs text-muted-foreground hover:bg-muted data-active:border-primary/20 data-active:bg-primary/10 data-active:text-primary data-active:shadow-none data-active:hover:bg-primary/10 dark:data-active:border-primary/20 dark:data-active:bg-primary/10 dark:data-active:text-primary"
                                        >
                                            {Icon && <Icon aria-hidden />}
                                            <span className="max-w-full truncate leading-tight">
                                                {area.key === allProperties.key
                                                    ? 'Properties'
                                                    : area.label}
                                            </span>
                                        </TabsTrigger>
                                    );
                                })}
                            </TabsList>
                        </div>
                        {areas.map((area) => (
                            <TabsContent
                                key={area.key}
                                value={area.key}
                                className="flex min-h-0 flex-col"
                            >
                                <AreaMenu
                                    area={area}
                                    onPick={() => setOpen(false)}
                                    onNightAudit={() => setAuditOpen(true)}
                                />
                            </TabsContent>
                        ))}
                    </Tabs>
                    <SheetFooter className="border-t p-2">
                        <BusinessDateIndicator />
                    </SheetFooter>
                </SheetContent>
            </Sheet>
            <NightAuditSheet open={auditOpen} onOpenChange={setAuditOpen} />
        </>
    );
}
