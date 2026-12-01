import { Head } from '@inertiajs/react';
import { CameraOff, Loader2, RefreshCw, ScanLine, WifiOff } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { useOnline } from '@/hooks/use-online';
import { useQrCamera } from '@/hooks/use-qr-camera';
import type { CameraStatus } from '@/hooks/use-qr-camera';
import { play, preload } from '@/lib/audio';
import { FEEDBACK_MS, OUTCOMES } from '@/lib/checkin';
import type { CheckInAnswer, Outcome } from '@/lib/checkin';
import { postJson } from '@/lib/http';
import KioskLayout from '@/layouts/kiosk-layout';
import { cn } from '@/lib/utils';

type Shown = {
    outcome: Outcome;
    name?: string | null;
    at?: string | null;
    note?: string;
};

/** The same code held up again right after an answer is ignored for this long. */
const REPEAT_IGNORE_MS = 5000;

const CAMERA_HELP: Partial<Record<CameraStatus, string>> = {
    denied: 'Izin kamera ditolak. Buka pengaturan situs di browser (ikon gembok di alamat), izinkan Kamera, lalu tekan "Coba lagi".',
    unavailable:
        'Kamera tidak ditemukan atau tidak bisa dipakai. Pastikan perangkat punya kamera dan tidak sedang dipakai aplikasi lain, atau pakai tab Cari manual di atas.',
    insecure:
        'Kamera hanya bisa dipakai di alamat https. Buka situs lewat https, atau pakai tab Cari manual di atas.',
    error: 'Kamera gagal dimulai. Muat ulang halaman, atau pakai tab Cari manual di atas.',
};

export default function Scanner() {
    const online = useOnline();
    const [shown, setShown] = useState<Shown | null>(null);
    const [sending, setSending] = useState(false);
    const recent = useRef(new Map<string, number>());
    const clear = useRef<number | null>(null);

    const finish = useCallback((answer: Shown) => {
        setSending(false);
        setShown(answer);
        play(OUTCOMES[answer.outcome].sound);

        if (clear.current !== null) {
            window.clearTimeout(clear.current);
        }

        clear.current = window.setTimeout(() => setShown(null), FEEDBACK_MS);
    }, []);

    const onDecode = useCallback(
        async (token: string) => {
            const last = recent.current.get(token);

            if (last && Date.now() - last < REPEAT_IGNORE_MS) {
                return;
            }

            recent.current.set(token, Date.now());
            setSending(true);

            try {
                const { status, data } = await postJson<CheckInAnswer>(
                    '/checkin/scan',
                    { token },
                );

                if (status === 200 && data) {
                    finish({
                        outcome: data.outcome,
                        name: data.name,
                        at: data.at,
                    });
                } else if (status === 401 || status === 419) {
                    finish({
                        outcome: 'error',
                        note: 'Sesi berakhir. Muat ulang halaman dan masuk lagi.',
                    });
                } else if (status === 429) {
                    finish({
                        outcome: 'error',
                        note: 'Terlalu banyak pemindaian. Tunggu sebentar, lalu pindai lagi.',
                    });
                } else {
                    finish({
                        outcome: 'error',
                        note: 'Server bermasalah. Pindai ulang QR yang sama untuk memastikan.',
                    });
                }
            } catch {
                // The answer never arrived: the check-in may or may not have happened. Never guess.
                finish({
                    outcome: 'error',
                    note: 'Hasil tidak pasti. Pindai ulang QR yang sama untuk memastikan (jika sudah masuk, akan tampil "sudah digunakan"), atau periksa lewat Cari manual.',
                });
            }
        },
        [finish],
    );

    const camera = useQrCamera({
        onDecode,
        // Nothing is decoded while a request runs, while an answer is on screen, or without a connection.
        paused: sending || shown !== null || !online,
    });

    useEffect(
        () => () => {
            if (clear.current !== null) {
                window.clearTimeout(clear.current);
            }
        },
        [],
    );

    function startCamera() {
        preload(); // this tap is what lets the browser play sound later
        void camera.start();
    }

    const view = shown ? OUTCOMES[shown.outcome] : null;
    const help = CAMERA_HELP[camera.status];

    return (
        <>
            <Head title="Pemindai" />
            <h1 className="sr-only">Pemindai tiket</h1>
            <div className="relative flex flex-1 flex-col">
                {!online && (
                    <div
                        role="alert"
                        className="flex items-center justify-center gap-2 bg-amber-400 p-3 text-center font-medium text-black"
                    >
                        <WifiOff className="size-5" aria-hidden="true" />
                        Tidak ada koneksi internet. Check-in dinonaktifkan
                        sampai tersambung kembali.
                    </div>
                )}

                <div className="relative min-h-[26rem] flex-1 bg-black">
                    <video
                        ref={camera.videoRef}
                        className="absolute inset-0 size-full object-contain"
                        muted
                        playsInline
                        aria-label="Tampilan kamera"
                    />

                    {camera.status === 'ready' && !shown && (
                        <>
                            {/* Aiming frame (decoration: the whole picture is read, not only the middle). */}
                            <div
                                className="pointer-events-none absolute inset-0 grid place-items-center"
                                aria-hidden="true"
                            >
                                <div className="relative size-[min(62vmin,20rem)]">
                                    <span className="absolute top-0 left-0 size-10 rounded-tl-2xl border-t-4 border-l-4 border-gold-light" />
                                    <span className="absolute top-0 right-0 size-10 rounded-tr-2xl border-t-4 border-r-4 border-gold-light" />
                                    <span className="absolute bottom-0 left-0 size-10 rounded-bl-2xl border-b-4 border-l-4 border-gold-light" />
                                    <span className="absolute right-0 bottom-0 size-10 rounded-br-2xl border-r-4 border-b-4 border-gold-light" />
                                </div>
                            </div>

                            <p
                                className="absolute inset-x-0 top-3 flex justify-center px-3"
                                aria-live="polite"
                            >
                                <span className="inline-flex items-center gap-2 rounded-full bg-black/65 px-4 py-2 text-sm font-medium text-white backdrop-blur">
                                    {sending ? (
                                        <Loader2 className="size-4 motion-safe:animate-spin" />
                                    ) : (
                                        <ScanLine className="size-4 text-gold-light" />
                                    )}
                                    {sending
                                        ? 'Memeriksa tiket…'
                                        : 'Arahkan QR tiket ke kamera'}
                                </span>
                            </p>

                            <div className="absolute right-3 bottom-3 flex gap-2">
                                {camera.devices.length > 1 && (
                                    <Button
                                        variant="secondary"
                                        className="h-11 border border-white/20 bg-black/65 px-4 text-white backdrop-blur hover:bg-black/80"
                                        onClick={camera.switchCamera}
                                    >
                                        <RefreshCw aria-hidden="true" /> Ganti
                                        kamera
                                    </Button>
                                )}
                                <Button
                                    variant="secondary"
                                    className="h-11 border border-white/20 bg-black/65 px-4 text-white backdrop-blur hover:bg-black/80"
                                    onClick={camera.stop}
                                >
                                    <CameraOff aria-hidden="true" /> Hentikan
                                    kamera
                                </Button>
                            </div>
                        </>
                    )}

                    {camera.status !== 'ready' && (
                        <div className="absolute inset-0 flex flex-col items-center justify-center gap-6 bg-background/95 p-6 text-center">
                            <div className="grid size-28 place-items-center rounded-full border border-primary/40 bg-primary/10 text-gold-light shadow-[0_0_60px_-10px_rgb(245_185_28/0.5)]">
                                {camera.status === 'idle' ||
                                camera.status === 'starting' ? (
                                    <ScanLine
                                        className="size-14"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CameraOff
                                        className="size-14"
                                        aria-hidden="true"
                                    />
                                )}
                            </div>
                            <div className="space-y-2">
                                <p className="text-2xl font-bold">
                                    {help
                                        ? 'Kamera belum bisa dipakai'
                                        : 'Siap memindai tiket'}
                                </p>
                                {help ? (
                                    <p
                                        role="alert"
                                        className="mx-auto max-w-md text-muted-foreground"
                                    >
                                        {help}
                                    </p>
                                ) : (
                                    <p className="mx-auto max-w-sm text-muted-foreground">
                                        Nyalakan kamera, lalu arahkan QR tiket
                                        peserta ke kamera.
                                    </p>
                                )}
                            </div>
                            <Button
                                size="lg"
                                className="h-14 px-10 text-lg font-bold shadow-[0_0_30px_-8px_rgb(245_185_28/0.7)]"
                                onClick={startCamera}
                                disabled={camera.status === 'starting'}
                            >
                                {camera.status === 'starting'
                                    ? 'Memulai kamera…'
                                    : help
                                      ? 'Coba lagi'
                                      : 'Mulai kamera'}
                            </Button>
                        </div>
                    )}

                    {view && shown && (
                        <button
                            type="button"
                            onClick={() => setShown(null)}
                            role="status"
                            aria-live="assertive"
                            className={cn(
                                'absolute inset-0 flex flex-col items-center justify-center gap-4 p-6 text-center',
                                view.tone,
                            )}
                        >
                            <span className="result-pop grid size-40 place-items-center rounded-full bg-white/15">
                                <view.icon
                                    className="size-24"
                                    aria-hidden="true"
                                />
                            </span>
                            <span className="text-3xl font-bold tracking-wide uppercase">
                                {view.title}
                            </span>
                            {shown.outcome === 'success' && shown.name && (
                                <span className="text-5xl leading-tight font-extrabold text-balance">
                                    {shown.name}
                                </span>
                            )}
                            {shown.outcome === 'used' && shown.at && (
                                <span className="text-xl">
                                    Check-in sebelumnya: {shown.at}
                                </span>
                            )}
                            <span className="text-2xl">{view.text}</span>
                            {shown.note && (
                                <span className="max-w-xl text-lg">
                                    {shown.note}
                                </span>
                            )}
                            <span className="absolute bottom-5 text-sm opacity-80">
                                Ketuk untuk menutup
                            </span>
                            <span
                                aria-hidden="true"
                                className="result-timer absolute inset-x-0 bottom-0 h-2 bg-white/70"
                                style={
                                    {
                                        '--ms': `${FEEDBACK_MS}ms`,
                                    } as CSSProperties
                                }
                            />
                        </button>
                    )}
                </div>
            </div>
        </>
    );
}

Scanner.layout = (page: ReactNode) => <KioskLayout>{page}</KioskLayout>;
