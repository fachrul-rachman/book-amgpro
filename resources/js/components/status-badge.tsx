import { cn } from '@/lib/utils';

// Colour carries meaning (amber waits, green approved, red turned down, grey cancelled, blue attended),
// and the word is always shown too.
const TONES: Record<string, string> = {
    pending: 'border-amber-300 bg-amber-100 text-amber-900',
    approved: 'border-green-300 bg-green-100 text-green-800',
    rejected: 'border-red-300 bg-red-100 text-red-800',
    cancelled: 'border-slate-300 bg-slate-200 text-slate-700',
    checked_in: 'border-blue-300 bg-blue-100 text-blue-800',
};

export function StatusBadge({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
                TONES[status] ?? 'border-border bg-muted text-foreground',
            )}
        >
            {label}
        </span>
    );
}
