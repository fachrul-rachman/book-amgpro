import { Check, Copy } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type State = 'idle' | 'copied' | 'failed';

let lastMessage = '';

/**
 * Copies a value to the clipboard. The answer ("Tersalin" or "Gagal menyalin") is shown in a bubble that is also
 * the live region, outside the button (a button's children are not reliably announced). The button is never
 * disabled, so keyboard focus stays and a failed copy can be retried. Without HTTPS the browser refuses the
 * copy: the failure is shown, and the value itself is selectable text.
 */
export function CopyButton({ value, what }: { value: string; what: string }) {
    const [state, setState] = useState<State>('idle');
    const [message, setMessage] = useState('');
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    async function copy() {
        clearTimeout(timer.current);
        let ok = true;

        try {
            await navigator.clipboard.writeText(value);
        } catch {
            ok = false;
        }

        let text = ok ? 'Tersalin' : 'Gagal menyalin, salin manual';

        // VoiceOver skips a message identical to the previous one; a no-break space makes it differ.
        if (text === lastMessage) {
            text += ' ';
        }

        lastMessage = text;
        setState(ok ? 'copied' : 'failed');
        setMessage('');
        requestAnimationFrame(() => setMessage(text));

        timer.current = setTimeout(() => {
            setState('idle');
            setMessage('');
        }, 2000);
    }

    return (
        <span className="relative inline-flex shrink-0">
            <Button
                type="button"
                variant="outline"
                onClick={copy}
                data-copied={state === 'copied' ? '' : undefined}
                data-failed={state === 'failed' ? '' : undefined}
                className="h-9 min-w-9 gap-1.5 px-3 data-copied:border-primary data-copied:text-gold-light"
            >
                {state === 'copied' ? <Check /> : <Copy />}
                Salin<span className="sr-only"> {what}</span>
            </Button>
            <span
                role="status"
                className={cn(
                    'pointer-events-none absolute -top-9 right-0 rounded-md bg-primary px-2 py-1 text-xs font-semibold whitespace-nowrap text-primary-foreground opacity-0 shadow-lg transition-opacity',
                    message && 'opacity-100',
                    state === 'failed' && 'bg-destructive',
                )}
            >
                {message}
            </span>
        </span>
    );
}
