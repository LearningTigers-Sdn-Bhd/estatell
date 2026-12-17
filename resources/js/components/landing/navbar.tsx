import { useEffect, useRef, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BedDouble,
    BotMessageSquare,
    Boxes,
    BriefcaseBusiness,
    Building2,
    ChevronDown,
    Globe,
    HeartHandshake,
    Hotel,
    LayoutDashboard,
    LockKeyhole,
    Menu,
    MonitorSmartphone,
    ReceiptText,
    RefreshCw,
    Smartphone,
    TreePine,
    TrendingUp,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { audiences } from './audiences';
import { menuGroups, servicesInGroup } from './services';
import { NavUser } from '@/components/nav-user';
import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { home, login } from '@/routes';

const links = [
    { href: '/#platform', label: 'Platform' },
    { href: '/#save-ota', label: 'Savings' },
    { href: '/#plans', label: 'Pricing' },
    { href: '/blog', label: 'Blog' },
    { href: '/contact', label: 'Contact Us' },
];

/** The icons that `menu.icon` in services.json and audiences.json can name. */
const menuIcons: Record<string, LucideIcon> = {
    BedDouble,
    BotMessageSquare,
    Boxes,
    BriefcaseBusiness,
    Building2,
    Globe,
    HeartHandshake,
    Hotel,
    LayoutDashboard,
    LockKeyhole,
    MonitorSmartphone,
    ReceiptText,
    RefreshCw,
    Smartphone,
    TreePine,
    TrendingUp,
};

type OpenMenu = 'services' | 'audiences' | null;

const triggerClass =
    'inline-flex min-h-11 items-center gap-1 rounded-full px-3 text-sm font-medium whitespace-nowrap text-foreground/70 transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-ring motion-reduce:transition-none';

/** Centred in the header, not under the button, so a wide panel never runs off a laptop screen. */
function panelClass(open: boolean) {
    return cn(
        'absolute inset-x-4 top-full mx-auto mt-2 max-w-4xl rounded-3xl border border-border bg-background p-4 shadow-lg shadow-foreground/10 transition-[opacity,translate,visibility] duration-200 ease-out motion-reduce:transition-none',
        open
            ? 'visible translate-y-0 opacity-100'
            : 'invisible -translate-y-2 opacity-0',
    );
}

function MenuTrigger({
    label,
    open,
    controls,
    onToggle,
}: {
    label: string;
    open: boolean;
    controls: string;
    onToggle: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onToggle}
            aria-expanded={open}
            aria-controls={controls}
            className={triggerClass}
        >
            {label}
            <ChevronDown
                className={cn(
                    'size-4 transition-transform duration-200 motion-reduce:transition-none',
                    open && 'rotate-180',
                )}
                aria-hidden="true"
            />
        </button>
    );
}

/** One row of a desktop menu panel: an icon tile, the name and a short line. */
function MenuItem({
    href,
    icon,
    name,
    line,
}: {
    href: string;
    icon: string;
    name: string;
    line: string;
}) {
    const Icon = menuIcons[icon];

    return (
        <a
            href={href}
            className="flex items-start gap-3 rounded-xl p-3 transition-colors hover:bg-muted focus-visible:outline-ring motion-reduce:transition-none"
        >
            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                {Icon && <Icon className="size-4.5" aria-hidden="true" />}
            </span>
            <span className="flex flex-col gap-0.5">
                <span className="text-sm font-medium text-foreground">
                    {name}
                </span>
                <span className="text-sm text-muted-foreground">{line}</span>
            </span>
        </a>
    );
}

/** The last cell of each desktop menu panel, so the columns end level. */
function TalkToUsCard({ className }: { className?: string }) {
    return (
        <a
            href="/contact"
            className={cn(
                'flex items-center gap-3 rounded-xl bg-primary/10 p-3 text-foreground transition-colors hover:bg-primary/15 focus-visible:outline-ring motion-reduce:transition-none',
                className,
            )}
        >
            <span className="size-10 shrink-0 overflow-hidden rounded-full bg-background">
                <img
                    src="/images/landing/contact-concierge.webp"
                    alt=""
                    width={900}
                    height={900}
                    loading="lazy"
                    className="size-full origin-top scale-250 object-cover"
                />
            </span>
            <span className="flex flex-col gap-0.5">
                <span className="text-sm font-medium">
                    Not sure where to start?
                </span>
                <span className="flex items-center gap-1 text-sm">
                    Talk to us
                    <ArrowRight className="size-3.5" aria-hidden="true" />
                </span>
            </span>
        </a>
    );
}

export function Navbar() {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const [openMenu, setOpenMenu] = useState<OpenMenu>(null);
    const menuButtonRef = useRef<HTMLButtonElement>(null);
    const menusRef = useRef<HTMLDivElement>(null);
    const toggleMenu = (menu: Exclude<OpenMenu, null>) =>
        setOpenMenu((current) => (current === menu ? null : menu));

    useEffect(() => {
        if (openMenu === null) {
            return;
        }

        const close = (event: Event) => {
            if (
                event instanceof KeyboardEvent
                    ? event.key === 'Escape'
                    : !menusRef.current?.contains(event.target as Node)
            ) {
                setOpenMenu(null);
            }
        };
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close);
        };
    }, [openMenu]);

    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 40);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    return (
        <header
            className={`fixed inset-x-0 top-0 z-40 pt-[env(safe-area-inset-top)] transition-[transform,padding] duration-300 ease-out motion-reduce:transition-none ${scrolled ? 'translate-y-3 pr-[max(0.75rem,env(safe-area-inset-right))] pl-[max(0.75rem,env(safe-area-inset-left))] sm:translate-y-4 sm:pr-[max(1.5rem,env(safe-area-inset-right))] sm:pl-[max(1.5rem,env(safe-area-inset-left))]' : 'translate-y-0 px-0'}`}
            onKeyDown={(event) => {
                if (event.key === 'Escape' && open) {
                    setOpen(false);
                    menuButtonRef.current?.focus();
                }
            }}
        >
            <div
                className={`relative mx-auto w-full border bg-background/95 text-foreground backdrop-blur-xl transition-[max-width,border-radius,border-color,box-shadow] duration-300 ease-out motion-reduce:transition-none ${scrolled ? 'max-w-7xl rounded-full border-border shadow-lg shadow-foreground/10' : 'max-w-[100vw] rounded-none border-transparent border-b-border'}`}
            >
                <div
                    className={`mx-auto flex min-h-18 max-w-7xl items-center justify-between gap-3 py-3 transition-[padding] duration-300 ease-out motion-reduce:transition-none ${scrolled ? 'px-4 sm:px-7' : 'pr-[max(1.25rem,env(safe-area-inset-right))] pl-[max(1.25rem,env(safe-area-inset-left))] sm:pr-[max(2rem,env(safe-area-inset-right))] sm:pl-[max(2rem,env(safe-area-inset-left))]'}`}
                >
                    <Link
                        href={home()}
                        onClick={(event) => {
                            setOpen(false);

                            // Already on the landing page: scroll up instead of visiting it again, which replays the welcome screen.
                            if (window.location.pathname === '/') {
                                event.preventDefault();
                                window.history.replaceState(
                                    window.history.state,
                                    '',
                                    '/',
                                );
                                window.scrollTo({ top: 0, behavior: 'smooth' });
                            }
                        }}
                        className="flex min-h-11 shrink-0 items-center rounded-lg focus-visible:outline-ring"
                        aria-label="Estatell home"
                    >
                        <img
                            src="/images/landing/estatell-logo.webp"
                            alt=""
                            width={809}
                            height={159}
                            loading="eager"
                            className="h-auto w-24 sm:w-28"
                        />
                    </Link>

                    <nav
                        className="hidden items-center gap-0.5 lg:flex"
                        aria-label="Primary"
                    >
                        <div
                            ref={menusRef}
                            className="flex items-center gap-0.5"
                        >
                            <MenuTrigger
                                label="Services"
                                open={openMenu === 'services'}
                                controls="services-menu"
                                onToggle={() => toggleMenu('services')}
                            />
                            <div
                                id="services-menu"
                                inert={openMenu !== 'services'}
                                className={panelClass(openMenu === 'services')}
                            >
                                <div className="grid grid-cols-3 gap-4">
                                    {menuGroups.map((group, index) => (
                                        <div key={group.key}>
                                            <p
                                                id={`services-menu-${group.key}`}
                                                className="px-3 pb-2 text-xs font-medium text-muted-foreground"
                                            >
                                                {group.label}
                                            </p>
                                            <ul
                                                aria-labelledby={`services-menu-${group.key}`}
                                            >
                                                {servicesInGroup(group.key).map(
                                                    (service) => (
                                                        <li key={service.slug}>
                                                            <MenuItem
                                                                href={`/services/${service.slug}`}
                                                                icon={
                                                                    service.menu
                                                                        .icon
                                                                }
                                                                name={
                                                                    service.name
                                                                }
                                                                line={
                                                                    service.menu
                                                                        .line
                                                                }
                                                            />
                                                        </li>
                                                    ),
                                                )}
                                                {index ===
                                                    menuGroups.length - 1 && (
                                                    <li>
                                                        <TalkToUsCard className="mt-1" />
                                                    </li>
                                                )}
                                            </ul>
                                        </div>
                                    ))}
                                </div>
                            </div>
                            <MenuTrigger
                                label="Who it's for"
                                open={openMenu === 'audiences'}
                                controls="audiences-menu"
                                onToggle={() => toggleMenu('audiences')}
                            />
                            <div
                                id="audiences-menu"
                                inert={openMenu !== 'audiences'}
                                className={panelClass(openMenu === 'audiences')}
                            >
                                <ul
                                    aria-label="Who it's for"
                                    className="grid grid-cols-3 gap-x-4 gap-y-1"
                                >
                                    {audiences.map((audience) => (
                                        <li key={audience.slug}>
                                            <MenuItem
                                                href={`/for/${audience.slug}`}
                                                icon={audience.menu.icon}
                                                name={audience.name}
                                                line={audience.menu.line}
                                            />
                                        </li>
                                    ))}
                                    <li>
                                        <TalkToUsCard />
                                    </li>
                                </ul>
                            </div>
                        </div>
                        {links.map((link) => (
                            <a
                                key={link.href}
                                href={link.href}
                                className="inline-flex min-h-11 items-center rounded-full px-3 text-sm font-medium whitespace-nowrap text-foreground/70 transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-ring motion-reduce:transition-none"
                            >
                                {link.label}
                            </a>
                        ))}
                    </nav>

                    <div className="flex min-w-0 items-center gap-2">
                        {auth.user ? (
                            <NavUser variant="landing" />
                        ) : (
                            <Link
                                href={login()}
                                className={cn(
                                    buttonVariants({ size: 'lg' }),
                                    'h-11 rounded-full px-6',
                                )}
                            >
                                Sign in
                            </Link>
                        )}
                        <button
                            ref={menuButtonRef}
                            type="button"
                            onClick={() => setOpen((value) => !value)}
                            aria-expanded={open}
                            aria-controls="mobile-navigation"
                            aria-label={open ? 'Close menu' : 'Open menu'}
                            className="inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-border text-foreground transition-colors hover:bg-muted focus-visible:outline-ring motion-reduce:transition-none lg:hidden"
                        >
                            {open ? (
                                <X className="size-5" aria-hidden="true" />
                            ) : (
                                <Menu className="size-5" aria-hidden="true" />
                            )}
                        </button>
                    </div>
                </div>

                <nav
                    id="mobile-navigation"
                    aria-label="Mobile"
                    inert={!open}
                    className={cn(
                        'absolute top-full right-[max(0.75rem,env(safe-area-inset-right))] left-[max(0.75rem,env(safe-area-inset-left))] mx-auto mt-3 max-h-[calc(100dvh-7rem-env(safe-area-inset-top)-env(safe-area-inset-bottom))] max-w-7xl overflow-y-auto overscroll-contain rounded-2xl border border-border bg-background p-3 shadow-lg shadow-foreground/10 transition-[opacity,translate,visibility] duration-200 ease-out motion-reduce:transition-none lg:hidden',
                        open
                            ? 'visible translate-y-0 opacity-100'
                            : 'invisible -translate-y-2 opacity-0',
                    )}
                >
                    {menuGroups.map((group) => (
                        <div key={group.key}>
                            <p className="px-4 pt-3 pb-1 text-xs font-medium text-muted-foreground">
                                {group.label}
                            </p>
                            {servicesInGroup(group.key).map((service) => (
                                <a
                                    key={service.slug}
                                    href={`/services/${service.slug}`}
                                    onClick={() => setOpen(false)}
                                    className="flex min-h-12 items-center justify-between rounded-xl px-4 text-base font-medium text-foreground/70 transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-ring motion-reduce:transition-none"
                                >
                                    {service.name}
                                    <ArrowRight
                                        className="size-4 text-foreground"
                                        aria-hidden="true"
                                    />
                                </a>
                            ))}
                        </div>
                    ))}
                    <p className="px-4 pt-3 pb-1 text-xs font-medium text-muted-foreground">
                        Who it's for
                    </p>
                    {audiences.map((audience) => (
                        <a
                            key={audience.slug}
                            href={`/for/${audience.slug}`}
                            onClick={() => setOpen(false)}
                            className="flex min-h-12 items-center justify-between rounded-xl px-4 text-base font-medium text-foreground/70 transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-ring motion-reduce:transition-none"
                        >
                            {audience.name}
                            <ArrowRight
                                className="size-4 text-foreground"
                                aria-hidden="true"
                            />
                        </a>
                    ))}
                    <hr className="my-2 border-border" />
                    {links.map((link) => (
                        <a
                            key={link.href}
                            href={link.href}
                            onClick={() => setOpen(false)}
                            className="flex min-h-12 items-center justify-between rounded-xl px-4 text-base font-medium text-foreground/70 transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-ring motion-reduce:transition-none"
                        >
                            {link.label}
                            <ArrowRight
                                className="size-4 text-foreground"
                                aria-hidden="true"
                            />
                        </a>
                    ))}
                </nav>
            </div>
        </header>
    );
}
