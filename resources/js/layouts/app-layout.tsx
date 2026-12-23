import { Link, router, usePage, usePoll } from '@inertiajs/react';
import {
    BarChart3,
    ChevronsLeft,
    ChevronsRight,
    ClipboardList,
    LayoutDashboard,
    ListChecks,
    LogOut,
    Menu,
    ScanLine,
    Settings,
    Users,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { usePendingTitle } from '@/hooks/use-pending-title';
import { cn } from '@/lib/utils';
import type { Auth, Role } from '@/types';

type NavItem = {
    href: string;
    label: string;
    icon: LucideIcon;
    /** Show the number of bookings waiting for a decision. */
    pending?: boolean;
};

// One layout for every signed-in role; later phases only add items here.
const NAV: Record<Role, NavItem[]> = {
    main_admin: [
        { href: '/admin', label: 'Dashboard', icon: LayoutDashboard },
        {
            href: '/admin/bookings',
            label: 'Pemesanan',
            icon: ClipboardList,
            pending: true,
        },
        { href: '/admin/reports', label: 'Laporan', icon: BarChart3 },
        {
            href: '/admin/eligibility',
            label: 'Peserta Gratis',
            icon: ListChecks,
        },
        { href: '/admin/accounts', label: 'Akun', icon: Users },
        { href: '/admin/settings', label: 'Pengaturan', icon: Settings },
    ],
    event_admin: [{ href: '/checkin', label: 'Check-in', icon: ScanLine }],
};

const ROLE_LABEL: Record<Role, string> = {
    main_admin: 'Admin Utama',
    event_admin: 'Admin Acara',
};

/** The sidebar starts folded to icons; the choice is remembered in this browser only. */
const EXPANDED_KEY = 'sidebar-expanded';

function readExpanded(): boolean {
    try {
        return window.localStorage.getItem(EXPANDED_KEY) === '1';
    } catch {
        return false;
    }
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { props, url } = usePage<{
        auth: Auth;
        pending_count: number | null;
        proof_review_enabled?: boolean;
    }>();
    const [open, setOpen] = useState(false);
    const [expanded, setExpanded] = useState(readExpanded);
    const user = props.auth.user;
    const pending = props.pending_count ?? 0;
    const path = url.split('?')[0];
    const only = ['pending_count', 'counts'];
    if (props.proof_review_enabled) {
        if (path === '/admin/bookings') {
            only.push('bookings');
        } else if (path.startsWith('/admin/bookings/')) {
            only.push('booking');
        }
    }

    // Refresh proof notes with the existing admin poll, keeping scroll position and input.
    usePoll(
        60_000,
        { only },
        { keepAlive: true, autoStart: user?.role === 'main_admin' },
    );
    usePendingTitle(pending);

    if (!user) {
        return <>{children}</>;
    }

    function toggleExpanded() {
        const next = !expanded;
        setExpanded(next);

        try {
            window.localStorage.setItem(EXPANDED_KEY, next ? '1' : '0');
        } catch {
            // Not remembered (private window): it still applies until the page is closed.
        }
    }

    // On a phone the menu is a drawer that always shows labels; the folded state only applies from "lg" up.
    const fold = !expanded && 'lg:hidden';
    const initial = user.name.trim().charAt(0).toUpperCase();

    return (
        <div
            className={cn(
                'min-h-screen lg:grid motion-safe:lg:transition-[grid-template-columns] motion-safe:lg:duration-200',
                expanded
                    ? 'lg:grid-cols-[15rem_1fr]'
                    : 'lg:grid-cols-[4.5rem_1fr]',
            )}
        >
            <header className="flex items-center justify-between border-b bg-sidebar px-4 py-2 lg:hidden">
                <span className="flex items-center gap-2 font-semibold">
                    <span className="grid size-8 place-items-center rounded-lg bg-primary text-sm font-bold text-primary-foreground">
                        AP
                    </span>
                    AMG Pro
                </span>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={open ? 'Tutup menu' : 'Buka menu'}
                    aria-expanded={open}
                    aria-controls="sidebar"
                    onClick={() => setOpen(!open)}
                >
                    {open ? <X /> : <Menu />}
                </Button>
            </header>

            <aside
                id="sidebar"
                className={cn(
                    'flex-col justify-between border-b bg-sidebar text-sidebar-foreground lg:sticky lg:top-0 lg:flex lg:h-screen lg:border-r lg:border-b-0',
                    open ? 'flex' : 'hidden',
                )}
            >
                <div>
                    <div className="hidden items-center gap-3 px-3 py-4 lg:flex">
                        <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-primary text-sm font-bold text-primary-foreground">
                            AP
                        </span>
                        <span className={cn('font-semibold', fold)}>
                            AMG Pro
                        </span>
                    </div>
                    <nav
                        aria-label="Menu utama"
                        className="flex flex-col gap-1 p-2"
                    >
                        {NAV[user.role].map(
                            ({
                                href,
                                label,
                                icon: Icon,
                                pending: showCount,
                            }) => {
                                // "/admin" is the parent of every admin page: only an exact match counts for it.
                                const active =
                                    path === href ||
                                    (href !== '/admin' &&
                                        path.startsWith(`${href}/`));
                                const count = showCount ? pending : 0;

                                return (
                                    <Link
                                        key={href}
                                        href={href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        onClick={() => setOpen(false)}
                                        className={cn(
                                            'group relative flex h-10 items-center gap-3 rounded-lg px-3 text-sm font-medium text-sidebar-foreground transition-colors hover:bg-sidebar-accent focus-visible:ring-3 focus-visible:ring-ring/40 focus-visible:outline-none',
                                            active &&
                                                'bg-sidebar-accent text-sidebar-accent-foreground',
                                        )}
                                    >
                                        <Icon
                                            className="size-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span
                                            className={cn(
                                                !expanded && 'lg:sr-only',
                                            )}
                                        >
                                            {label}
                                        </span>
                                        {count > 0 && (
                                            <span
                                                className={cn(
                                                    'ml-auto min-w-6 rounded-full bg-amber-400 px-1.5 py-0.5 text-center text-xs font-bold text-amber-950',
                                                    !expanded &&
                                                        'lg:absolute lg:top-0.5 lg:right-0.5 lg:ml-0 lg:min-w-4 lg:px-1 lg:py-0 lg:text-[10px] lg:leading-4',
                                                )}
                                            >
                                                {count}
                                                <span className="sr-only">
                                                    {' '}
                                                    menunggu persetujuan
                                                </span>
                                            </span>
                                        )}
                                        {!expanded && (
                                            <span
                                                aria-hidden="true"
                                                className="pointer-events-none absolute left-full z-30 ml-3 hidden rounded-md bg-slate-800 px-2 py-1 text-xs whitespace-nowrap text-white opacity-0 shadow-lg transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 lg:block"
                                            >
                                                {label}
                                            </span>
                                        )}
                                    </Link>
                                );
                            },
                        )}
                    </nav>
                </div>

                <div className="space-y-1 border-t p-2">
                    <button
                        type="button"
                        onClick={toggleExpanded}
                        aria-expanded={expanded}
                        aria-controls="sidebar"
                        className="hidden h-10 w-full items-center gap-3 rounded-lg px-3 text-sm text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/40 focus-visible:outline-none lg:flex"
                    >
                        {expanded ? (
                            <ChevronsLeft
                                className="size-5 shrink-0"
                                aria-hidden="true"
                            />
                        ) : (
                            <ChevronsRight
                                className="size-5 shrink-0"
                                aria-hidden="true"
                            />
                        )}
                        <span className={cn(!expanded && 'lg:sr-only')}>
                            {expanded ? 'Ciutkan menu' : 'Perluas menu'}
                        </span>
                    </button>

                    <div
                        className={cn(
                            'flex items-center gap-3 px-2 py-1',
                            !expanded && 'lg:flex-col lg:gap-1 lg:px-0',
                        )}
                    >
                        <span
                            className="grid size-8 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground"
                            title={user.name}
                            aria-hidden="true"
                        >
                            {initial}
                        </span>
                        <div className={cn('min-w-0 flex-1 text-sm', fold)}>
                            <p className="truncate font-medium">{user.name}</p>
                            <p className="text-muted-foreground">
                                {ROLE_LABEL[user.role]}
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Keluar"
                            title="Keluar"
                            onClick={() => router.post('/logout')}
                        >
                            <LogOut />
                        </Button>
                    </div>
                </div>
            </aside>

            <main className="min-w-0 p-4 lg:p-8">{children}</main>
        </div>
    );
}
