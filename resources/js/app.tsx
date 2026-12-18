import { createInertiaApp, router } from '@inertiajs/react';
import { FlashToaster } from '@/components/flash-toaster';
import { hasBrand } from '@/components/landing/seo';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AdminLayout from '@/layouts/admin-layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import GuestLayout from '@/layouts/guest-layout';
import OnboardingLayout from '@/layouts/onboarding-layout';
import OwnerLayout from '@/layouts/owner-layout';
import PartnerLayout from '@/layouts/partner-layout';
import PortalLayout from '@/layouts/portal-layout';
import PosLayout from '@/layouts/pos-layout';
import QrLayout from '@/layouts/qr-layout';
import AccountLayout from '@/layouts/account/layout';
import { forgetLeaving, noteLeaving, pageTitle } from '@/lib/came-from';
import { applyThemePackage } from '@/lib/theme-package';
import { setUrlDefaults } from '@/wayfinder';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => {
        if (!title) {
            return appName;
        }

        return hasBrand(title) ? title : `${title} - ${appName}`;
    },
    layout: (name, page) => {
        switch (true) {
            case name === 'errors':
            case name === 'terminal-locked':
            case name === 'landing':
            case name === 'contact':
            case name.startsWith('services/'):
            case name.startsWith('for/'):
            case name.startsWith('legal/'):
            case name.startsWith('blog/'):
                return null;
            case name.startsWith('auth/'):
            case name.startsWith('invitations/'):
            case name === 'property/suspended':
            case name === 'onboarding/waiting':
                return AuthLayout;
            case name.startsWith('onboarding/'):
                return OnboardingLayout;
            case name === 'registration/guest':
            case name === 'registration/done':
            case name.startsWith('concierge/'):
            case name === 'receipt/claim':
                return GuestLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name.startsWith('partner/'):
                return PartnerLayout;
            case name.startsWith('owner/'):
                return OwnerLayout;
            case name.startsWith('portal/'):
                return PortalLayout;
            case name === 'view-as/show':
                // A support user sees the page in the layout they came from.
                return page.props.adminNavigation ? AdminLayout : PartnerLayout;
            case name.startsWith('pos/'):
                return PosLayout;
            case name.startsWith('qr/'):
                return QrLayout;
            case name.startsWith('account/'):
                return AccountLayout;
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app, { page }) {
        // A page's breadcrumb links are built before AppLayout renders, so the property default is set here as well. Without
        // it the server render writes `/p/$property/...` and the browser writes the real code, which breaks hydration.
        setUrlDefaults({
            property: (page.props.property as { code?: string } | null)?.code,
        });

        return (
            <TooltipProvider delay={0}>
                <FlashToaster>{app}</FlashToaster>
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// The server sets the property's theme package on the first render; later visits can open another property or a
// page that keeps the default colours.
router.on('navigate', (event) => {
    applyThemePackage(
        document.documentElement,
        event.detail.page.props.themePackage,
    );
});

// Record pages go back to the page they were opened from. Note the page being left on each full GET visit; the
// address bar has the filters that the Timeline and Room View keep there without a visit.
router.on('before', (event) => {
    const { visit } = event.detail;

    if (
        visit.method !== 'get' ||
        visit.prefetch ||
        visit.only.length > 0 ||
        visit.except.length > 0
    ) {
        return;
    }

    noteLeaving({
        href: window.location.pathname + window.location.search,
        label: pageTitle(document.title, appName),
    });
});

// Back and Forward move without a visit: no page was left by a click, so a record keeps the page it has. The
// browser fires this before Inertia draws the page. SSR has no window, so it only listens in the browser.
if (typeof window !== 'undefined') {
    window.addEventListener('popstate', forgetLeaving);
}
