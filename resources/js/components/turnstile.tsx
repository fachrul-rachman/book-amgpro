import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';

type TurnstileApi = {
    render: (
        element: HTMLElement,
        options: {
            sitekey: string;
            action: string;
            theme: 'dark';
            appearance: 'interaction-only';
            callback: (token: string) => void;
            'expired-callback': () => void;
            'error-callback': () => void;
            'timeout-callback': () => void;
        },
    ) => string;
    reset: (widgetId: string) => void;
    remove: (widgetId: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SCRIPT_SRC =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

let loading: Promise<void> | null = null;

function loadScript(): Promise<void> {
    if (window.turnstile) {
        return Promise.resolve();
    }

    loading ??= new Promise<void>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_SRC;
        script.async = true;
        const fail = () => {
            script.remove();
            loading = null;
            reject(new Error('turnstile'));
        };
        script.onload = () => (window.turnstile ? resolve() : fail());
        script.onerror = fail;
        document.head.appendChild(script);
    });

    return loading;
}

type Props = {
    siteKey: string;
    /** One action per protected form; the server checks it. */
    action: string;
    onToken: (token: string) => void;
    /** Change this value to get a fresh challenge (tokens are single use). */
    resetSignal: number;
};

export function Turnstile({ siteKey, action, onToken, resetSignal }: Props) {
    const container = useRef<HTMLDivElement>(null);
    const widgetId = useRef<string | null>(null);
    const callback = useRef(onToken);
    const [attempt, setAttempt] = useState(0);
    const [error, setError] = useState<string | null>(null);

    callback.current = onToken;

    useEffect(() => {
        let cancelled = false;
        setError(null);

        function fail(message: string) {
            if (!cancelled) {
                callback.current('');
                setError(message);
            }
        }

        loadScript()
            .then(() => {
                if (cancelled || !container.current || !window.turnstile) {
                    return;
                }

                widgetId.current = window.turnstile.render(container.current, {
                    sitekey: siteKey,
                    action,
                    // Both public forms are dark; the widget would otherwise follow the visitor's system theme.
                    theme: 'dark',
                    // Invisible unless Cloudflare needs the visitor to prove something: most people never see it.
                    appearance: 'interaction-only',
                    callback: (token) => {
                        if (!cancelled) {
                            setError(null);
                            callback.current(token);
                        }
                    },
                    'expired-callback': () =>
                        fail('Verifikasi keamanan kedaluwarsa.'),
                    'error-callback': () => fail('Verifikasi keamanan gagal.'),
                    'timeout-callback': () =>
                        fail('Waktu verifikasi keamanan habis.'),
                });
            })
            .catch(() =>
                fail(
                    'Verifikasi keamanan gagal dimuat. Periksa koneksi internet Anda.',
                ),
            );

        return () => {
            cancelled = true;
            // A removed widget leaves no valid token behind.
            callback.current('');

            if (widgetId.current) {
                window.turnstile?.remove(widgetId.current);
                widgetId.current = null;
            }
        };
    }, [siteKey, action, attempt]);

    useEffect(() => {
        if (resetSignal > 0 && widgetId.current) {
            callback.current('');
            window.turnstile?.reset(widgetId.current);
        }
    }, [resetSignal]);

    return (
        <>
            <div ref={container} />
            {error && (
                <div className="space-y-2 text-sm">
                    <p role="alert" className="text-destructive">
                        {error}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setAttempt((n) => n + 1)}
                    >
                        Coba lagi
                    </Button>
                </div>
            )}
        </>
    );
}
