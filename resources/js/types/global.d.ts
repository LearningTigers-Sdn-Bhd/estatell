import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            siteUrl: string;
            auth: Auth;
            impersonation: App.Data.Platform.ImpersonationData | null;
            supportTwoFactor: { required: boolean } | null;
            isDemo: boolean;
            docsUrl: string;
            property: App.Data.Property.PropertySummaryData | null;
            /** The theme package of a staff page under `/p/{code}`; null means the default colours. */
            themePackage: App.Data.Property.ThemePackageData | null;
            businessDate: App.Data.NightAudit.BusinessDateData | null;
            adminNavigation: App.Data.Navigation.NavGroupData[] | null;
            /** MillionSend teams that are paused; admins only, null for everyone else. */
            mailPauses: App.Data.Platform.MailTeamPauseData[] | null;
            partnerNavigation: App.Data.Navigation.NavItemData[] | null;
            portalNavigation: App.Data.Navigation.NavItemData[] | null;
            portalCompany: {
                companyName: string;
                propertyName: string;
                propertyCode: string;
                logoUrl: string | null;
            } | null;
            portalSwitcher: App.Data.Portal.PortalSwitcherData[] | null;
            /** The other properties a staff user may open, for the navbar switcher. Empty with one property. */
            propertySwitcher: App.Data.Property.PropertySummaryData[];
            /** The groups the staff user may open in group mode, for the top of the switcher. */
            groupSwitcher: { id: number; name: string }[];
            /** The group of a group-mode page (`/g/{group}`), null elsewhere. */
            propertyGroup: { id: number; name: string } | null;
            accountNavigation: App.Data.Navigation.NavItemData[] | null;
            navigation: App.Data.Navigation.StaffNavigationData | null;
            channelRemovals: App.Data.Channels.ChannelRemovalData[];
            commandShortcuts: App.Data.Navigation.NavItemData[];
            /** Whether the navbar shows the Chat handovers button (property pages with the AI assistant and `front-desk.view`). */
            showChatHandovers: boolean;
            chatInbox: { ai: boolean; ota: boolean };
            /** Whether the MyKad Reader chip and guest-row toggles show (property pages with the MyKad Reader feature). */
            mykadReaderOn: boolean;
            /** Whether the rates pages show the Holidays and events tab (property pages with the Holidays and events feature). */
            marketCalendarOn: boolean;
            /** Whether the rates pages show the Dynamic rates tab (property pages with the Dynamic rates feature). */
            dynamicRatesOn: boolean;
            sidebarOpen: boolean;
            onboarding?: App.Data.Onboarding.OnboardingProgressData | null;
            csrfToken: string;
            bookingMode?: App.Enums.BookingEngineMode;
            bookingWebsiteHeader?: App.Data.BookingEngine.BookingWebsiteHeaderData;
            /** The property's transport modes, on Settings › Transportation pages only. */
            transportModes?: App.Enums.TransportMode[];
            [key: string]: unknown;
        };
    }
}
