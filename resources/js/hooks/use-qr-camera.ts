import { useCallback, useEffect, useRef, useState } from 'react';

export type CameraStatus =
    | 'idle'
    | 'starting'
    | 'ready'
    | 'denied'
    | 'unavailable'
    | 'insecure'
    | 'error';

type Detector = {
    detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
};

/** Native BarcodeDetector when the browser has it, otherwise the bundled ZXing-based one (wasm served by us). */
async function createDetector(): Promise<Detector> {
    const native = (
        window as unknown as {
            BarcodeDetector?: {
                new (options: { formats: string[] }): Detector;
                getSupportedFormats?: () => Promise<string[]>;
            };
        }
    ).BarcodeDetector;

    if (native) {
        try {
            const formats = await native.getSupportedFormats?.();

            if (!formats || formats.includes('qr_code')) {
                return new native({ formats: ['qr_code'] });
            }
        } catch {
            // fall through to the bundled detector
        }
    }

    const [{ BarcodeDetector, prepareZXingModule }, wasm] = await Promise.all([
        import('barcode-detector/ponyfill'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ]);

    prepareZXingModule({
        overrides: {
            locateFile: (path: string, prefix: string) =>
                path.endsWith('.wasm') ? wasm.default : prefix + path,
        },
    });

    return new BarcodeDetector({ formats: ['qr_code'] });
}

type Options = {
    /** Called with the text of every QR code seen (the caller decides what to do with it). */
    onDecode: (value: string) => void;
    /** While true, frames are not decoded (a request or the result screen is in progress). */
    paused: boolean;
};

/**
 * The camera and the QR decoding loop. The camera only starts from start() (a tap), prefers the rear camera,
 * can switch between cameras, and is always released when the page is left.
 */
export function useQrCamera({ onDecode, paused }: Options) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const timer = useRef<number | null>(null);
    const busy = useRef(false);
    const pausedRef = useRef(paused);
    const onDecodeRef = useRef(onDecode);
    const detector = useRef<Detector | null>(null);
    const [status, setStatus] = useState<CameraStatus>('idle');
    const [devices, setDevices] = useState<MediaDeviceInfo[]>([]);
    const deviceIndex = useRef(-1);

    pausedRef.current = paused;
    onDecodeRef.current = onDecode;

    const stop = useCallback(() => {
        if (timer.current !== null) {
            window.clearInterval(timer.current);
            timer.current = null;
        }

        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;

        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }

        setStatus('idle');
    }, []);

    const open = useCallback(async (deviceId?: string) => {
        if (!window.isSecureContext) {
            setStatus('insecure');

            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            setStatus('unavailable');

            return;
        }

        setStatus('starting');

        try {
            stream.current?.getTracks().forEach((track) => track.stop());
            stream.current = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: deviceId
                    ? { deviceId: { exact: deviceId } }
                    : {
                          facingMode: { ideal: 'environment' },
                          width: { ideal: 1280 },
                          height: { ideal: 720 },
                      },
            });

            const video = videoRef.current;

            if (!video) {
                return;
            }

            video.srcObject = stream.current;
            await video.play();
            detector.current ??= await createDetector();

            const all = await navigator.mediaDevices.enumerateDevices();
            setDevices(all.filter((d) => d.kind === 'videoinput'));
            const current = stream.current
                .getVideoTracks()[0]
                ?.getSettings().deviceId;
            deviceIndex.current = all
                .filter((d) => d.kind === 'videoinput')
                .findIndex((d) => d.deviceId === current);

            if (timer.current === null) {
                timer.current = window.setInterval(async () => {
                    const v = videoRef.current;

                    if (
                        pausedRef.current ||
                        busy.current ||
                        !v ||
                        v.readyState < 2 ||
                        !detector.current
                    ) {
                        return;
                    }

                    busy.current = true;

                    try {
                        const found = await detector.current.detect(v);

                        if (found[0]?.rawValue) {
                            onDecodeRef.current(found[0].rawValue);
                        }
                    } catch {
                        // A frame that cannot be read is just skipped.
                    } finally {
                        busy.current = false;
                    }
                }, 200);
            }

            setStatus('ready');
        } catch (error) {
            const name = (error as DOMException).name;
            setStatus(
                name === 'NotAllowedError' || name === 'SecurityError'
                    ? 'denied'
                    : name === 'NotFoundError' ||
                        name === 'OverconstrainedError'
                      ? 'unavailable'
                      : 'error',
            );
        }
    }, []);

    const switchCamera = useCallback(() => {
        if (devices.length < 2) {
            return;
        }

        const next = (deviceIndex.current + 1) % devices.length;
        void open(devices[next].deviceId);
    }, [devices, open]);

    // Release the camera whenever the page is left or hidden by navigation.
    useEffect(() => {
        window.addEventListener('pagehide', stop);

        return () => {
            window.removeEventListener('pagehide', stop);
            stop();
        };
    }, [stop]);

    return {
        videoRef,
        status,
        devices,
        start: () => open(),
        stop,
        switchCamera,
    };
}
