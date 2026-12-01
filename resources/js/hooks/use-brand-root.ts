import { useEffect } from 'react';

/** Dark behind the page as well (overscroll, the browser's own controls) while a branded layout is on screen. */
export function useBrandRoot(): void {
    useEffect(() => {
        document.documentElement.classList.add('brand-root');

        return () => document.documentElement.classList.remove('brand-root');
    }, []);
}
