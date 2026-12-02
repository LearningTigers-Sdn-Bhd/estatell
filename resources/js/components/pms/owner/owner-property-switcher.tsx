import { Link } from '@inertiajs/react';
import { Building2, ChevronsUpDown } from 'lucide-react';
import { OwnerPropertyLogo } from '@/components/pms/owner/owner-property-logo';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { index, show } from '@/routes/owner';

type Property = App.Data.UnitOwners.OwnerSwitcherData;

export function OwnerPropertySwitcher({
    property,
    otherProperties,
}: {
    property: Property;
    otherProperties: Property[];
}) {
    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        render={
                            <SidebarMenuButton
                                size="lg"
                                tooltip={property.name}
                                aria-label={`Switch property, now ${property.name}`}
                            />
                        }
                    >
                        <OwnerPropertyLogo {...property} />
                        <span className="truncate font-semibold">
                            {property.name}
                        </span>
                        <ChevronsUpDown className="ml-auto group-data-[collapsible=icon]:hidden" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="min-w-56 rounded-lg"
                        align="start"
                        side="bottom"
                    >
                        {otherProperties.map((item) => (
                            <DropdownMenuItem
                                key={item.code}
                                render={<Link href={show(item.code)} />}
                            >
                                <OwnerPropertyLogo {...item} />
                                <span className="truncate">{item.name}</span>
                            </DropdownMenuItem>
                        ))}
                        {otherProperties.length > 0 && (
                            <DropdownMenuSeparator />
                        )}
                        <DropdownMenuItem render={<Link href={index()} />}>
                            <Building2 />
                            All properties
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
