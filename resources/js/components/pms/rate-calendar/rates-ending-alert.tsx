import { useForm } from '@inertiajs/react';
import { ChevronDown, TriangleAlert } from 'lucide-react';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Spinner } from '@/components/ui/spinner';
import { extend } from '@/routes/rates/calendar';

function EndingPlan({
    ending,
    canManage,
}: {
    ending: App.Data.Rates.RateCalendarEndingData;
    canManage: boolean;
}) {
    const form = useForm({});

    return (
        <li className="flex items-center gap-3 px-3 py-2">
            <div className="flex min-w-0 flex-1 flex-col gap-x-4 gap-y-0.5 md:flex-row md:items-baseline">
                <span className="font-medium md:w-48 md:shrink-0">
                    {ending.ratePlanName}
                </span>
                <span className="text-muted-foreground">
                    {ending.roomTypeNames.join(', ')}
                </span>
            </div>
            {canManage && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`Extend ${ending.ratePlanName} 12 months`}
                    disabled={form.processing}
                    focusableWhenDisabled
                    onClick={() =>
                        form.post(extend.url({ ratePlan: ending.ratePlanId }), {
                            preserveScroll: true,
                        })
                    }
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    Extend 12 months
                </Button>
            )}
        </li>
    );
}

/**
 * The rates ending warning: plans with their own prices whose room types have no price for the next 60 days.
 * Staff who can manage rates get an Extend button for each plan. It starts as its title, so the grid keeps the height.
 */
export function RatesEndingAlert({
    ending,
    canManage,
}: {
    ending: App.Data.Rates.RateCalendarEndingData[];
    canManage: boolean;
}) {
    if (ending.length === 0) {
        return null;
    }

    return (
        <Alert className="overflow-hidden border-warning/40 p-0">
            <Collapsible>
                <CollapsibleTrigger className="group flex w-full cursor-pointer items-center gap-2.5 bg-warning/10 px-3 py-2 text-left transition-colors outline-none hover:bg-warning/15 focus-visible:inset-ring-2 focus-visible:inset-ring-ring">
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-md bg-warning/20 text-warning-text">
                        <TriangleAlert aria-hidden className="size-4" />
                    </span>
                    <span className="font-medium">Prices are running out</span>
                    <Badge
                        variant="outline"
                        className="border-warning/40 tabular-nums"
                    >
                        {ending.length}{' '}
                        {ending.length === 1 ? 'rate plan' : 'rate plans'}
                    </Badge>
                    <ChevronDown
                        aria-hidden
                        className="ml-auto size-4 shrink-0 text-warning-text transition-transform group-aria-expanded:rotate-180"
                    />
                </CollapsibleTrigger>
                <CollapsibleContent className="border-t border-warning/40">
                    <p className="px-3 py-2 text-muted-foreground">
                        These room types have no price for the next 60 days.
                        {canManage &&
                            ' Extend copies the last 7 days forward for 12 months. Stop sell and closed dates are not copied.'}
                    </p>
                    <ul className="max-h-64 divide-y overflow-y-auto border-t">
                        {ending.map((plan) => (
                            <EndingPlan
                                key={plan.ratePlanId}
                                ending={plan}
                                canManage={canManage}
                            />
                        ))}
                    </ul>
                </CollapsibleContent>
            </Collapsible>
        </Alert>
    );
}
