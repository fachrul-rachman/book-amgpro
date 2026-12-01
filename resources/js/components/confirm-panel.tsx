import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

type Props = {
    /** Text on the button that opens the panel. */
    label: string;
    /** Explains what will happen; shown inside the panel before confirming. */
    warning: string;
    /** Text on the final button. */
    confirmLabel: string;
    url: string;
    /** When true the person must type a reason (it is sent as `reason`). */
    reason?: boolean;
    destructive?: boolean;
    /** An approval: green. */
    success?: boolean;
    error?: string;
    /** HTTP method of the action. Deleting a record uses `delete`. */
    method?: 'post' | 'delete';
};

/** Two steps for final actions: open the panel, read the warning (and give a reason), then confirm. */
export function ConfirmPanel({
    label,
    warning,
    confirmLabel,
    url,
    reason = false,
    destructive = false,
    success = false,
    error,
    method = 'post',
}: Props) {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const panelId = `${url}-panel`;

    function confirm(event: FormEvent) {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setOpen(false),
        };

        if (method === 'delete') {
            router.delete(url, options);
        } else {
            router.post(url, reason ? { reason: text } : {}, options);
        }
    }

    if (!open) {
        return (
            <Button
                type="button"
                variant={destructive ? 'destructive' : 'default'}
                className={cn(success && 'bg-green-700 hover:bg-green-800')}
                aria-expanded={false}
                aria-controls={panelId}
                onClick={() => setOpen(true)}
            >
                {label}
            </Button>
        );
    }

    return (
        <form
            id={panelId}
            onSubmit={confirm}
            className="w-full space-y-3 rounded-xl border bg-muted/50 p-4"
        >
            <p className="text-sm">{warning}</p>
            {reason && (
                <div className="space-y-2">
                    <Label htmlFor={`${panelId}-reason`}>Alasan (wajib)</Label>
                    <Textarea
                        id={`${panelId}-reason`}
                        required
                        minLength={3}
                        maxLength={1000}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                    />
                </div>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            <div className="flex gap-2">
                <Button
                    type="submit"
                    variant={destructive ? 'destructive' : 'default'}
                    className={cn(
                        success && 'bg-green-700 hover:bg-green-800',
                        // The last step of a destructive action is solid red, so it cannot be mistaken for a harmless one.
                        destructive &&
                            'bg-destructive text-white hover:bg-destructive/90',
                    )}
                    disabled={busy || (reason && text.trim().length < 3)}
                >
                    {busy ? 'Memproses…' : confirmLabel}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setOpen(false)}
                >
                    Batal
                </Button>
            </div>
        </form>
    );
}
