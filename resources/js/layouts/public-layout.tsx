import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

import { useBrandRoot } from '@/hooks/use-brand-root';

/** The frame of the public pages: the event stage, the logo, one centred column. */
export default function PublicLayout({ children }: { children: ReactNode }) {
    useBrandRoot();

    return (
        <div className="dark brand relative isolate min-h-dvh bg-background text-foreground">
            <div className="brand-stage" aria-hidden="true" />
            {/* A small logo in the top-left corner. On a wide screen it sits beside the column, level with the top of the banner. */}
            <header className="px-4 pt-4 lg:absolute lg:top-8 lg:left-8 lg:p-0">
                <Link
                    href="/"
                    className="inline-block rounded-lg focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <img
                        src="/brand/logo-hero.webp"
                        width={800}
                        height={519}
                        alt="AMGPRO I Am The Hero, Annual Celebration Januari 2027"
                        className="h-auto w-24 drop-shadow-[0_6px_20px_rgb(245_185_28/0.25)] sm:w-28 lg:w-32"
                        fetchPriority="high"
                    />
                </Link>
            </header>
            <main className="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 pt-3 pb-16 lg:pt-8">
                {children}
            </main>
        </div>
    );
}
