import { useEffect } from 'react';

const BADGE = /^\(\d+\) /;

/**
 * Puts the number of bookings waiting for a decision in front of the browser tab's title, e.g. "(4) Pemesanan - AMG Pro",
 * so it can be seen from another tab. Every page change rewrites the title, so a watcher puts the number back.
 */
export function usePendingTitle(count: number): void {
    useEffect(() => {
        const apply = () => {
            const base = document.title.replace(BADGE, '');
            const next = count > 0 ? `(${count}) ${base}` : base;

            if (document.title !== next) {
                document.title = next;
            }
        };

        apply();

        // Inertia swaps the whole <title> element on every page change, so watch the head, not the element.
        const watcher = new MutationObserver(apply);
        watcher.observe(document.head, {
            childList: true,
            characterData: true,
            subtree: true,
        });

        return () => {
            watcher.disconnect();
            document.title = document.title.replace(BADGE, '');
        };
    }, [count]);
}
