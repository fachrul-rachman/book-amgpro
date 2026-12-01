import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, ScanLine, Search, Volume2, VolumeX } from 'lucide-react';
import { useSyncExternalStore } from 'react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { useBrandRoot } from '@/hooks/use-brand-root';
import { isMuted, setMuted, subscribeMuted } from '@/lib/audio';
import { cn } from '@/lib/utils';
import type { Auth } from '@/types';

const TABS = [
    { href: '/checkin', label: 'Pemindai', icon: ScanLine },
    { href: '/checkin/search', label: 'Cari manual', icon: Search },
];

/**
 * Frame for the door: one slim bar (the only place to switch between scanning and manual search, plus sound and
 * sign out) and the whole rest of the screen for the task.
 */
export default function KioskLayout({ children }: { children: ReactNode }) {
    const { props, url } = usePage<{ auth: Auth; name: string }>();
    const muted = useSyncExternalStore(subscribeMuted, isMuted, () => false);
    useBrandRoot();

    return (
        <div className="dark brand relative isolate flex min-h-dvh flex-col bg-background text-foreground">
            <div className="brand-glow" aria-hidden="true" />

            <header className="sticky top-0 z-20 flex items-center gap-3 border-b bg-card/80 px-3 py-2 backdrop-blur">
                <img
                    src="/favicon.svg"
                    width={36}
                    height={36}
                    alt=""
                    aria-hidden="true"
                    className="hidden size-9 sm:block"
                />

                <nav
                    aria-label="Menu check-in"
                    className="flex gap-1 rounded-xl bg-muted p-1"
                >
                    {TABS.map(({ href, label, icon: Icon }) => {
                        const active =
                            url === href || url.startsWith(`${href}?`);

                        return (
                            <Link
                                key={href}
                                href={href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex h-10 items-center gap-2 rounded-lg px-3 text-sm font-medium transition-colors focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none sm:px-4',
                                    active
                                        ? 'bg-primary font-semibold text-primary-foreground shadow'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Icon className="size-4" aria-hidden="true" />
                                {label}
                            </Link>
                        );
                    })}
                </nav>

                <div className="ml-auto flex items-center gap-1">
                    <span className="hidden max-w-40 truncate text-sm text-muted-foreground md:inline">
                        {props.auth.user?.name}
                    </span>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-10"
                        aria-label={muted ? 'Nyalakan suara' : 'Matikan suara'}
                        onClick={() => setMuted(!muted)}
                    >
                        {muted ? <VolumeX /> : <Volume2 />}
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-10"
                        aria-label="Keluar"
                        onClick={() => router.post('/logout')}
                    >
                        <LogOut />
                    </Button>
                </div>
            </header>

            <main className="flex flex-1 flex-col">{children}</main>
        </div>
    );
}
