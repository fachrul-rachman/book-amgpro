import { Ban, CircleCheck, CircleX, TriangleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import type { Sound } from '@/lib/audio';

/** What the server answered for one check-in attempt. */
export type CheckInAnswer = {
    outcome: 'success' | 'used' | 'cancelled' | 'invalid';
    name: string | null;
    at: string | null;
};

/** The five things a person at the door can see: colour AND icon AND words, never colour alone. */
export type Outcome = CheckInAnswer['outcome'] | 'error';

export type OutcomeView = {
    tone: string;
    icon: LucideIcon;
    title: string;
    text: string;
    sound: Sound;
};

export const OUTCOMES: Record<Outcome, OutcomeView> = {
    success: {
        tone: 'bg-green-700 text-white',
        icon: CircleCheck,
        title: 'Berhasil',
        text: 'Check-in berhasil, silakan masuk.',
        sound: 'berhasil',
    },
    used: {
        tone: 'bg-red-700 text-white',
        icon: CircleX,
        title: 'Sudah digunakan',
        text: 'Tiket sudah digunakan.',
        sound: 'digunakan',
    },
    invalid: {
        tone: 'bg-red-700 text-white',
        icon: CircleX,
        title: 'Tidak valid',
        text: 'Tiket tidak valid.',
        sound: 'tidak-valid',
    },
    cancelled: {
        tone: 'bg-red-700 text-white',
        icon: Ban,
        title: 'Tidak berlaku',
        text: 'Tiket tidak berlaku.',
        sound: 'tidak-berlaku',
    },
    error: {
        tone: 'bg-amber-400 text-black',
        icon: TriangleAlert,
        title: 'Masalah koneksi',
        text: 'Silakan hubungi petugas.',
        sound: 'hubungi-petugas',
    },
};

/** How long the answer stays on screen before the scanner is ready again (tunable during real-device testing). */
export const FEEDBACK_MS = 3000;
