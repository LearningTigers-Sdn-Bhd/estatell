import type { useForm } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import type { MarketDeleteDialog } from '@/components/pms/market-calendar/market-delete-dialog';
import type { RouteQueryOptions } from '@/wayfinder';

type SubmitRoute = Extract<
    Parameters<ReturnType<typeof useForm>['submit']>[0],
    { url: string }
>;
type DeleteForm = ComponentProps<typeof MarketDeleteDialog>['form'];

/** The routes of the holidays and events page: those of the admins, or those of a property. */
export type MarketRoutes = {
    index: (query: RouteQueryOptions['query']) => string;
    /** Adds without an id, and changes the one with the id otherwise. */
    saveCalendar: (id?: number) => SubmitRoute;
    saveDate: (id?: number) => SubmitRoute;
    /** Reads the holiday feeds now. Only admins have this. */
    sync?: () => string;
    /** Shows or hides a shared calendar. Only a property has this choice. */
    showCalendar?: (id: number) => string;
    destroyCalendar: (id: number) => DeleteForm;
    destroyDate: (id: number) => DeleteForm;
};
