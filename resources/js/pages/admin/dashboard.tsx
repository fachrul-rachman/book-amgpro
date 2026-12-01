import { Head, Link } from '@inertiajs/react';
import { Clock, UserCheck, Users } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import AppLayout from '@/layouts/app-layout';
import { formatCount } from '@/lib/format';
import { cn } from '@/lib/utils';

type Props = {
    counts: { registrants: number; pending: number; present: number };
};

type Card = {
    href: string;
    label: string;
    value: number;
    icon: LucideIcon;
    /** Something is waiting for the admin: the card is highlighted. */
    attention?: boolean;
};

export default function Dashboard({ counts }: Props) {
    const cards: Card[] = [
        {
            href: '/admin/bookings',
            label: 'Total pendaftar',
            value: counts.registrants,
            icon: Users,
        },
        {
            href: '/admin/bookings?status=pending',
            label: 'Butuh persetujuan',
            value: counts.pending,
            icon: Clock,
            attention: counts.pending > 0,
        },
        {
            href: '/admin/bookings?status=checked_in',
            label: 'Sudah hadir',
            value: counts.present,
            icon: UserCheck,
        },
    ];

    return (
        <>
            <Head title="Dashboard" />
            <div className="space-y-6">
                <h1 className="text-xl font-semibold">Dashboard</h1>

                <ul className="grid gap-4 sm:grid-cols-3">
                    {cards.map(
                        ({ href, label, value, icon: Icon, attention }) => (
                            <li key={label}>
                                <Link
                                    href={href}
                                    className={cn(
                                        'panel flex h-full items-center gap-4 p-5 transition-shadow hover:shadow-md focus-visible:ring-3 focus-visible:ring-ring/40 focus-visible:outline-none',
                                        attention &&
                                            'border-amber-400 bg-amber-50',
                                    )}
                                >
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'grid size-12 shrink-0 place-items-center rounded-xl',
                                            attention
                                                ? 'bg-amber-200 text-amber-900'
                                                : 'bg-accent text-primary',
                                        )}
                                    >
                                        <Icon className="size-6" />
                                    </span>
                                    <span className="min-w-0">
                                        <span className="block text-sm text-muted-foreground">
                                            {label}
                                        </span>
                                        <span
                                            className={cn(
                                                'block text-3xl font-bold tabular-nums',
                                                attention && 'text-amber-900',
                                            )}
                                        >
                                            {formatCount(value)}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ),
                    )}
                </ul>
            </div>
        </>
    );
}

Dashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
