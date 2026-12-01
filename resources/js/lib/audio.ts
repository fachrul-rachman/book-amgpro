/**
 * Spoken feedback for the door. The recordings are files bundled with the app (public/audio), not an online
 * service. They never say a name or any private detail. The mute choice is remembered in this browser only.
 */
export type Sound =
    | 'berhasil'
    | 'digunakan'
    | 'tidak-valid'
    | 'tidak-berlaku'
    | 'hubungi-petugas';

const MUTE_KEY = 'kiosk-muted';
const listeners = new Set<() => void>();
const cache = new Map<Sound, HTMLAudioElement>();

function read(): boolean {
    try {
        return window.localStorage.getItem(MUTE_KEY) === '1';
    } catch {
        return false;
    }
}

let muted = typeof window === 'undefined' ? false : read();

export function isMuted(): boolean {
    return muted;
}

export function setMuted(value: boolean): void {
    muted = value;

    try {
        window.localStorage.setItem(MUTE_KEY, value ? '1' : '0');
    } catch {
        // Not remembered (private window): it still applies until the page is closed.
    }

    listeners.forEach((listener) => listener());
}

export function subscribeMuted(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

/** Call from a click (starting the camera) so the browser allows sound later. */
export function preload(): void {
    (
        [
            'berhasil',
            'digunakan',
            'tidak-valid',
            'tidak-berlaku',
            'hubungi-petugas',
        ] as Sound[]
    ).forEach((sound) => {
        if (!cache.has(sound)) {
            const audio = new Audio(`/audio/${sound}.wav`);
            audio.preload = 'auto';
            cache.set(sound, audio);
        }
    });
}

export function play(sound: Sound): void {
    if (muted) {
        return;
    }

    preload();
    const audio = cache.get(sound);

    if (audio) {
        audio.currentTime = 0;
        // A refused or failed play is fine: the screen already shows the result.
        void audio.play().catch(() => undefined);
    }
}
