import { useEffect, useId, useRef } from 'react';
import type { ReactNode } from 'react';

type Props = {
    step: number;
    title: string;
    focusOnMount?: boolean;
    /** Something small on the right of the title, e.g. the ticket phase. */
    aside?: ReactNode;
    children: ReactNode;
};

/** One numbered part of a public form. */
export function StepCard({
    step,
    title,
    focusOnMount,
    aside,
    children,
}: Props) {
    const id = useId();
    const section = useRef<HTMLElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (focusOnMount) {
            heading.current?.focus({ preventScroll: true });
            section.current?.scrollIntoView({ block: 'start' });
        }
    }, [focusOnMount]);

    return (
        <section
            ref={section}
            aria-labelledby={id}
            className="brand-card scroll-mt-4 p-5 sm:p-6"
        >
            <div className="mb-5 flex items-center gap-3">
                <span
                    aria-hidden="true"
                    className="grid size-9 shrink-0 place-items-center rounded-full bg-primary text-base font-bold text-primary-foreground shadow-[0_0_20px_-2px_rgb(245_185_28/0.55)]"
                >
                    {step}
                </span>
                <h2
                    ref={heading}
                    id={id}
                    tabIndex={focusOnMount ? -1 : undefined}
                    className="text-lg font-semibold"
                >
                    <span className="sr-only">Langkah {step}: </span>
                    {title}
                </h2>
                {aside && <div className="ml-auto">{aside}</div>}
            </div>
            {children}
        </section>
    );
}

/** A small gold pill, e.g. "Early Bird 1". */
export function Pill({ children }: { children: ReactNode }) {
    return (
        <span className="inline-flex items-center rounded-full border border-primary/40 bg-primary/10 px-3 py-1 text-sm font-medium text-gold-light">
            {children}
        </span>
    );
}
