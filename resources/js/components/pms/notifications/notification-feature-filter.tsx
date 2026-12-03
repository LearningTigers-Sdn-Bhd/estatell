import { ChevronDown } from 'lucide-react';
import { NotificationIcon } from '@/components/pms/notification-icon';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

type Option = App.Data.Notifications.NotificationFeatureOptionData;
type Feature = App.Enums.NotificationFeature;

/**
 * The feature filter of the notification sheet: which features the list shows. Saved on the account as the features
 * the user hides. At least one feature stays ticked; Reset shows them all. It never stops a notification. During
 * support "view as" it shows the user's choice but cannot change it.
 * See docs/04-notifications/05-in-app-notifications.md#feature-filter.
 */
export function NotificationFeatureFilter({
    features,
    readOnly,
    onHiddenChange,
}: {
    features: Option[];
    readOnly: boolean;
    onHiddenChange: (hidden: Feature[]) => void;
}) {
    const hidden = features
        .filter((feature) => feature.hidden)
        .map((feature) => feature.value);
    const shown = features.length - hidden.length;

    const toggle = (feature: Feature, show: boolean) =>
        onHiddenChange(
            show
                ? hidden.filter((value) => value !== feature)
                : [...hidden, feature],
        );

    return (
        <div className="flex items-center justify-between gap-2 border-b px-4 py-2">
            <DropdownMenu>
                <DropdownMenuTrigger
                    className={buttonVariants({
                        variant: 'outline',
                        size: 'sm',
                    })}
                >
                    Features: {shown} of {features.length}
                    <ChevronDown data-icon="inline-end" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-56">
                    {features.map((feature) => (
                        <DropdownMenuCheckboxItem
                            key={feature.value}
                            checked={!feature.hidden}
                            disabled={
                                readOnly || (!feature.hidden && shown === 1)
                            }
                            onCheckedChange={(checked) =>
                                toggle(feature.value, checked)
                            }
                        >
                            <NotificationIcon
                                name={feature.icon}
                                className="size-4 text-muted-foreground"
                            />
                            {feature.label}
                        </DropdownMenuCheckboxItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
            {!readOnly && hidden.length > 0 && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => onHiddenChange([])}
                >
                    Reset
                </Button>
            )}
        </div>
    );
}
