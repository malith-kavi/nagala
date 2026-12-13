import ApplicationLogo from '@/Components/ApplicationLogo';
import FlashMessage from '@/Components/Site/FlashMessage';
import { Transition, TransitionChild } from '@headlessui/react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    BedDouble,
    Boxes,
    CalendarDays,
    ChevronDown,
    ExternalLink,
    Globe,
    Home,
    Image,
    LayoutDashboard,
    LogOut,
    Mail,
    MapPin,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Package,
    Receipt,
    Settings,
    ShoppingCart,
    Tags,
    UserCog,
    Users,
    UsersRound,
    UtensilsCrossed,
    Warehouse,
    WifiOff,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

/**
 * Sidebar sections. `admin: true` hides an entry (or a whole section) from cashiers, who only use the POS.
 * A `collapsible` section folds away and opens by itself when one of its pages is showing.
 */
const sections = [
    {
        admin: true,
        items: [
            { label: 'Dashboard', route: 'admin.dashboard', match: 'admin.dashboard', icon: LayoutDashboard },
            { label: 'Bookings', route: 'admin.bookings.index', match: 'admin.bookings.*', icon: CalendarDays, badge: 'pendingBookings' },
            { label: 'Messages', route: 'admin.messages.index', match: 'admin.messages.*', icon: Mail, badge: 'unreadMessages' },
        ],
    },
    {
        title: 'POS & Billing',
        items: [
            { label: 'New sale', route: 'admin.pos.sale', match: 'admin.pos.sale', icon: ShoppingCart },
            { label: 'Bills', route: 'admin.pos.bills.index', match: 'admin.pos.bills.*', icon: Receipt },
            {
                label: 'Rooms',
                route: 'admin.pos.rooms.index',
                match: ['admin.pos.rooms.*', 'admin.pos.folio.*'],
                icon: BedDouble,
                badge: 'inHouse',
                badgeTone: 'muted',
            },
            { label: 'Customers', route: 'admin.pos.customers.index', match: 'admin.pos.customers.*', icon: Users },
            { label: 'Items', route: 'admin.pos.items.index', match: 'admin.pos.items.*', icon: Tags, admin: true },
            { label: 'Reports', route: 'admin.pos.reports', match: 'admin.pos.reports', icon: BarChart3, admin: true },
            { label: 'Staff', route: 'admin.staff.index', match: 'admin.staff.*', icon: UsersRound, admin: true },
        ],
    },
    {
        title: 'Store',
        admin: true,
        items: [
            { label: 'Raw stock', route: 'admin.store.index', match: 'admin.store.index', icon: Warehouse },
            { label: 'Store items', route: 'admin.store.items.index', match: 'admin.store.items.*', icon: Boxes },
        ],
    },
    {
        title: 'Website',
        icon: Globe,
        collapsible: true,
        admin: true,
        items: [
            { label: 'Cottages', route: 'admin.cottages.index', match: 'admin.cottages.*', icon: Home },
            { label: 'Packages', route: 'admin.packages.index', match: 'admin.packages.*', icon: Package },
            { label: 'Nearby Places', route: 'admin.places.index', match: 'admin.places.*', icon: MapPin },
            { label: 'Food Menu', route: 'admin.menu.index', match: 'admin.menu.*', icon: UtensilsCrossed },
            { label: 'Gallery', route: 'admin.gallery.index', match: 'admin.gallery.*', icon: Image },
            { label: 'Site settings', route: 'admin.settings.edit', match: 'admin.settings.*', icon: Settings },
        ],
    },
    {
        items: [{ label: 'My Account', route: 'profile.edit', match: 'profile.*', icon: UserCog }],
    },
];

const isCurrent = (match) => [].concat(match).some((m) => route().current(m));

const COLLAPSE_KEY = 'admin-sidebar-collapsed';
const readCollapsed = () => {
    try {
        return typeof window !== 'undefined' && window.localStorage.getItem(COLLAPSE_KEY) === '1';
    } catch {
        return false;
    }
};

function NavItem({ item, onNavigate, counts, collapsed }) {
    const active = isCurrent(item.match);
    const count = item.badge ? counts?.[item.badge] : 0;
    const muted = item.badgeTone === 'muted';
    return (
        <Link
            href={route(item.route)}
            // Fetch the page's data on hover (or as a tap starts), so the click opens it without a
            // wait on a slow connection. Any save clears these copies (app.jsx), so they're never stale.
            prefetch
            cacheFor="30s"
            onClick={onNavigate}
            title={collapsed ? item.label + (count > 0 ? ` (${count})` : '') : undefined}
            aria-label={collapsed ? item.label : undefined}
            aria-current={active ? 'page' : undefined}
            className={`relative flex items-center rounded-lg text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-400 ${
                collapsed ? 'h-10 justify-center' : 'gap-3 px-3 py-2'
            } ${active ? 'bg-white/15 text-white' : 'text-cream-200/80 hover:bg-white/10 hover:text-white'}`}
        >
            {active && <span className="absolute inset-y-1.5 left-0 w-1 rounded-r-full bg-gold-400" aria-hidden="true" />}
            <item.icon className="h-[18px] w-[18px] shrink-0" />
            {!collapsed && <span className="truncate">{item.label}</span>}
            {count > 0 &&
                (collapsed ? (
                    <span
                        className={`absolute right-1 top-1 min-w-[18px] rounded-full px-1 text-center text-[10px] font-bold leading-[18px] ${
                            muted ? 'bg-white/25 text-cream-50' : 'bg-gold-500 text-forest-950'
                        }`}
                    >
                        {count > 99 ? '99+' : count}
                    </span>
                ) : (
                    <span
                        className={`ml-auto rounded-full px-2 py-0.5 text-xs font-bold ${muted ? 'bg-white/15 text-cream-100' : 'bg-gold-500 text-forest-950'}`}
                    >
                        {count}
                    </span>
                ))}
        </Link>
    );
}

function Section({ section, onNavigate, counts, collapsed }) {
    const hasActive = section.items.some((item) => isCurrent(item.match));
    const [open, setOpen] = useState(hasActive);
    const items = section.items.map((item) => (
        <NavItem key={item.route} item={item} onNavigate={onNavigate} counts={counts} collapsed={collapsed} />
    ));

    // On the icon rail every section is a plain stack of icons, set apart by a thin rule.
    if (collapsed) {
        return <div className="space-y-1 border-t border-white/10 pt-3 first:border-t-0 first:pt-0">{items}</div>;
    }

    if (section.collapsible) {
        return (
            <div>
                <button
                    type="button"
                    onClick={() => setOpen((o) => !o)}
                    aria-expanded={open}
                    className={`flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-400 ${
                        hasActive && !open ? 'bg-white/15 text-white' : 'text-cream-200/80'
                    }`}
                >
                    <section.icon className="h-[18px] w-[18px]" />
                    {section.title}
                    <ChevronDown className={`ml-auto h-4 w-4 transition-transform ${open ? 'rotate-180' : ''}`} />
                </button>
                {open && <div className="ml-5 mt-1 space-y-0.5 border-l border-white/10 pl-2">{items}</div>}
            </div>
        );
    }

    return (
        <div className="space-y-0.5">
            {section.title && <p className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-cream-200/50">{section.title}</p>}
            {items}
        </div>
    );
}

function Sidebar({ onNavigate, collapsed = false }) {
    const { adminCounts, auth } = usePage().props;
    const isAdmin = !!auth.user?.is_admin;
    const visible = sections
        .filter((s) => isAdmin || !s.admin)
        .map((s) => ({ ...s, items: s.items.filter((i) => isAdmin || !i.admin) }))
        .filter((s) => s.items.length);
    const footerLink = `flex items-center rounded-lg text-sm text-cream-200/80 transition hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-400 ${
        collapsed ? 'h-10 w-full justify-center' : 'w-full gap-3 px-3 py-2'
    }`;

    return (
        <div className="flex h-full flex-col bg-forest-900 text-cream-100">
            <Link
                href={route(isAdmin ? 'admin.dashboard' : 'admin.pos.sale')}
                className={`flex justify-center ${collapsed ? 'px-2 py-4' : 'px-4 py-5'}`}
                onClick={onNavigate}
                title={collapsed ? 'Nagala Eco Cottage' : undefined}
            >
                {collapsed ? <ApplicationLogo light stacked className="h-10" /> : <ApplicationLogo light className="h-[60px]" />}
            </Link>
            <nav className={`scrollbar-none flex-1 overflow-y-auto pb-3 ${collapsed ? 'space-y-3 px-2' : 'space-y-3 px-3'}`}>
                {visible.map((section, i) => (
                    <Section key={section.title ?? i} section={section} onNavigate={onNavigate} counts={adminCounts} collapsed={collapsed} />
                ))}
            </nav>
            <div className={`space-y-1 border-t border-white/10 ${collapsed ? 'p-2' : 'p-3'}`}>
                <a href={route('home')} target="_blank" rel="noreferrer" className={footerLink} title={collapsed ? 'View website' : undefined}>
                    <ExternalLink className="h-[18px] w-[18px]" /> {!collapsed && 'View website'}
                </a>
                <Link href={route('logout')} method="post" as="button" className={footerLink} title={collapsed ? 'Log out' : undefined}>
                    <LogOut className="h-[18px] w-[18px]" /> {!collapsed && 'Log out'}
                </Link>
            </div>
        </div>
    );
}

/** True while the device has no network connection. */
function useOffline() {
    const [offline, setOffline] = useState(() => typeof navigator !== 'undefined' && navigator.onLine === false);
    useEffect(() => {
        const update = () => setOffline(navigator.onLine === false);
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
        return () => {
            window.removeEventListener('online', update);
            window.removeEventListener('offline', update);
        };
    }, []);
    return offline;
}

export default function AdminLayout({ title, actions, children }) {
    const [open, setOpen] = useState(false);
    const [collapsed, setCollapsed] = useState(readCollapsed);
    const { auth } = usePage().props;
    const user = auth.user;
    const offline = useOffline();

    useEffect(() => {
        try {
            window.localStorage.setItem(COLLAPSE_KEY, collapsed ? '1' : '0');
        } catch {
            // Private mode: the choice just isn't remembered.
        }
    }, [collapsed]);

    // "[" folds the sidebar away and back, unless the keypress is going into a field.
    useEffect(() => {
        const onKey = (e) => {
            if (e.key !== '[' || e.metaKey || e.ctrlKey || e.altKey) return;
            const el = e.target;
            if (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName)) return;
            setCollapsed((c) => !c);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    return (
        <div className="min-h-screen bg-stone-100 print:min-h-0 print:bg-white">
            <Head title={`${title} · Admin`} />

            <aside
                className={`fixed inset-y-0 left-0 z-40 hidden overflow-hidden transition-[width] duration-300 ease-smooth lg:block print:!hidden ${
                    collapsed ? 'w-16' : 'w-64'
                }`}
            >
                <Sidebar collapsed={collapsed} />
            </aside>

            {/* Mobile menu: the sidebar slides in over a fading backdrop */}
            <Transition show={open}>
                <div className="fixed inset-0 z-50 lg:hidden">
                    <TransitionChild>
                        <div
                            className="absolute inset-0 bg-black/50 transition-opacity duration-300 ease-smooth data-[closed]:opacity-0"
                            onClick={() => setOpen(false)}
                        />
                    </TransitionChild>
                    <TransitionChild>
                        <aside className="absolute inset-y-0 left-0 w-64 transition-transform duration-300 ease-smooth data-[closed]:-translate-x-full">
                            <Sidebar onNavigate={() => setOpen(false)} />
                        </aside>
                    </TransitionChild>
                </div>
            </Transition>

            <div className={`transition-[padding] duration-300 ease-smooth print:!pl-0 ${collapsed ? 'lg:pl-16' : 'lg:pl-64'}`}>
                <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-stone-200 bg-white/90 px-4 backdrop-blur sm:px-6 print:hidden">
                    <button
                        type="button"
                        className="rounded-lg p-2 text-stone-600 hover:bg-stone-100 hover:text-stone-900 lg:hidden"
                        onClick={() => setOpen(true)}
                        aria-label="Open menu"
                    >
                        {open ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
                    </button>
                    <button
                        type="button"
                        className="hidden rounded-lg p-2 text-stone-500 transition hover:bg-stone-100 hover:text-stone-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-forest-500 lg:inline-flex"
                        onClick={() => setCollapsed((c) => !c)}
                        aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                        aria-pressed={collapsed}
                        title={`${collapsed ? 'Expand' : 'Collapse'} sidebar  [`}
                    >
                        {collapsed ? <PanelLeftOpen className="h-5 w-5" /> : <PanelLeftClose className="h-5 w-5" />}
                    </button>
                    <span className="hidden h-6 w-px bg-stone-200 lg:block" aria-hidden="true" />
                    <h1 className="truncate text-lg font-semibold text-stone-900">{title}</h1>
                    <div className="ml-auto flex items-center gap-3">
                        {actions}
                        {user && (
                            <Link
                                href={route('profile.edit')}
                                className="hidden items-center gap-2 rounded-full py-1 pl-1 pr-3 transition hover:bg-stone-100 sm:flex"
                                title="My account"
                            >
                                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-forest-700 text-sm font-bold uppercase text-white">
                                    {user.name?.trim()?.[0] ?? '?'}
                                </span>
                                <span className="leading-tight">
                                    <span className="block max-w-[10rem] truncate text-sm font-medium text-stone-800">{user.name}</span>
                                    <span className="block text-[11px] text-stone-500">{user.is_admin ? 'Admin' : 'Cashier'}</span>
                                </span>
                            </Link>
                        )}
                    </div>
                </header>
                {offline && (
                    <div role="status" className="sticky top-16 z-20 flex items-center gap-2 bg-red-600 px-4 py-2 text-sm font-medium text-white sm:px-6 print:hidden">
                        <WifiOff className="h-4 w-4 shrink-0" aria-hidden="true" />
                        No internet connection. Changes won&rsquo;t save until it&rsquo;s back.
                    </div>
                )}
                <main className="p-4 sm:p-6 lg:p-8 print:!p-0">{children}</main>
            </div>
            <div className="print:hidden">
                <FlashMessage />
            </div>
        </div>
    );
}
