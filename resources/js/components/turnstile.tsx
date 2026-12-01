import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';

type TurnstileApi = {
    render: (
        element: HTMLElement,
        options: {
            sitekey: string;
            action: string;
            theme: 'dark';
            callback: (token: string) => void;
            'expired-callback': () => void;
            'error-callback': () => void;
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
        script.onload = () => resolve();
        script.onerror = () => {
            script.remove();
            loading = null;
            reject(new Error('turnstile'));
        };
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
    const [failed, setFailed] = useState(false);

    callback.current = onToken;

    useEffect(() => {
        let cancelled = false;
        setFailed(false);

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
                    callback: (token) => callback.current(token),
                    'expired-callback': () => callback.current(''),
                    'error-callback': () => callback.current(''),
                });
            })
            .catch(() => !cancelled && setFailed(true));

        return () => {
            cancelled = true;

            if (widgetId.current) {
                window.turnstile?.remove(widgetId.current);
                widgetId.current = null;
            }
        };
    }, [siteKey, action, attempt]);

    useEffect(() => {
        if (resetSignal > 0 && widgetId.current) {
            window.turnstile?.reset(widgetId.current);
            callback.current('');
        }
    }, [resetSignal]);

    if (failed) {
        return (
            <div role="alert" className="space-y-2 text-sm">
                <p className="text-destructive">
                    Verifikasi keamanan gagal dimuat. Periksa koneksi internet
                    Anda.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setAttempt(attempt + 1)}
                >
                    Coba lagi
                </Button>
            </div>
        );
    }

    return <div ref={container} />;
}
