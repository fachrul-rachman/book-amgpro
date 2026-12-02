import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    CircleCheck,
    Clock,
    Search as SearchIcon,
    Ticket,
    UserSearch,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import {
    BookingCheckbox,
    BulkBookingActions,
    useBookingSelection,
} from '@/components/bulk-booking-actions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useOnline } from '@/hooks/use-online';
import KioskLayout from '@/layouts/kiosk-layout';
import { play } from '@/lib/audio';
import { OUTCOMES } from '@/lib/checkin';
import type { CheckInAnswer, Outcome } from '@/lib/checkin';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';

type Row = {
    id: number;
    agency_code: string;
    full_name: string;
    ticket: string;
    status: string;
    status_label: string;
    can_check_in: boolean;
    finished: boolean;
    checked_in_at: string | null;
};

type Props = {
    q: string;
    min_query: number;
    results: {
        data: Row[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
};

type Answer = { outcome: Outcome; at?: string | null; note?: string };

/** One line about where the person stands: an icon AND words, never colour alone. */
function standing(row: Row): { icon: LucideIcon; tone: string; text: string } {
    if (row.finished) {
        return {
            icon: Ban,
            tone: 'text-red-300',
            text: `Percobaan sebelumnya: ${row.status_label}. Tidak bisa masuk dengan pemesanan ini.`,
        };
    }

    if (row.status === 'checked_in') {
        return {
            icon: CircleCheck,
            tone: 'text-green-400',
            text: `Sudah check-in pada ${row.checked_in_at}`,
        };
    }

    if (row.status === 'approved') {
        return {
            icon: Ticket,
            tone: 'text-gold-light',
            text: 'Tiket valid, belum check-in',
        };
    }

    return {
        icon: Clock,
        tone: 'text-muted-foreground',
        text: 'Belum disetujui, belum bisa masuk',
    };
}

function ResultRow({
    row,
    selection,
}: {
    row: Row;
    selection: ReturnType<typeof useBookingSelection>;
}) {
    const online = useOnline();
    const [confirming, setConfirming] = useState(false);
    const [busy, setBusy] = useState(false);
    const [answer, setAnswer] = useState<Answer | null>(null);

    async function checkIn() {
        setBusy(true);

        try {
            const { status, data } = await postJson<CheckInAnswer>(
                `/checkin/bookings/${row.id}`,
                {},
            );
            const next: Answer =
                status === 200 && data
                    ? { outcome: data.outcome, at: data.at }
                    : {
                          outcome: 'error',
                          note: 'Sesi berakhir atau server bermasalah. Muat ulang halaman, lalu cek status peserta ini.',
                      };

            setAnswer(next);
            play(OUTCOMES[next.outcome].sound);
        } catch {
            // The answer never arrived: do not assume anything, check the list again.
            setAnswer({
                outcome: 'error',
                note: 'Hasil tidak pasti. Muat ulang daftar untuk melihat status terbaru sebelum mencoba lagi.',
            });
            play('hubungi-petugas');
        } finally {
            setBusy(false);
            setConfirming(false);
            router.reload({ only: ['results'] });
        }
    }

    const view = answer ? OUTCOMES[answer.outcome] : null;
    const state = standing(row);

    return (
        <li
            className={cn(
                'brand-card p-4 sm:p-5',
                row.finished && 'opacity-75',
            )}
        >
            <p className="text-xl font-semibold">{row.full_name}</p>
            <div className="mt-1 flex flex-wrap items-center gap-2">
                <span className="rounded-md bg-muted px-2 py-0.5 font-mono text-sm">
                    {row.agency_code}
                </span>
                <span className="text-sm text-muted-foreground">
                    {row.ticket}
                </span>
            </div>

            <p
                className={cn(
                    'mt-3 flex items-start gap-2 text-sm',
                    state.tone,
                )}
            >
                <state.icon
                    className="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span>{state.text}</span>
            </p>

            {view && answer && (
                <p
                    role="status"
                    aria-live="assertive"
                    className={cn(
                        'mt-3 flex items-start gap-2 rounded-xl p-3 font-medium',
                        view.tone,
                    )}
                >
                    <view.icon
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        {view.text}
                        {answer.outcome === 'used' && answer.at
                            ? ` (check-in: ${answer.at})`
                            : ''}
                        {answer.note ? ` ${answer.note}` : ''}
                    </span>
                </p>
            )}

            {(row.can_check_in ||
                selection.selected.some(({ id }) => id === row.id)) && (
                <BookingCheckbox row={row} selection={selection} showLabel />
            )}

            {row.can_check_in &&
                !confirming &&
                selection.selected.length === 0 && (
                    <Button
                        className="mt-4 h-12 w-full text-base font-bold sm:w-auto sm:px-8"
                        onClick={() => setConfirming(true)}
                        disabled={!online}
                    >
                        Check-in
                        <span className="sr-only"> {row.full_name}</span>
                    </Button>
                )}
            {!online && (
                <p role="alert" className="mt-3 text-sm text-amber-300">
                    Tidak ada koneksi. Check-in dinonaktifkan.
                </p>
            )}

            {confirming && (
                <div className="mt-4 space-y-3 rounded-xl border border-primary/40 bg-primary/5 p-4">
                    <p>
                        Check-in <strong>{row.full_name}</strong> (
                        {row.agency_code})? Ini tidak bisa dibatalkan oleh
                        petugas pintu.
                    </p>
                    <div className="flex gap-2">
                        <Button
                            className="h-12 flex-1 text-base font-bold sm:flex-none sm:px-8"
                            onClick={checkIn}
                            disabled={busy || !online}
                        >
                            {busy ? 'Memproses…' : 'Ya, check-in'}
                        </Button>
                        <Button
                            variant="outline"
                            className="h-12 px-6 text-base"
                            onClick={() => setConfirming(false)}
                        >
                            Batal
                        </Button>
                    </div>
                </div>
            )}
        </li>
    );
}

export default function Search({ q, min_query, results }: Props) {
    const [term, setTerm] = useState(q);
    const selection = useBookingSelection();

    function submit(event: FormEvent) {
        event.preventDefault();
        router.get('/checkin/search', term ? { q: term } : {}, {
            preserveState: true,
        });
    }

    return (
        <>
            <Head title="Cari manual" />
            <div className="mx-auto w-full max-w-3xl space-y-5 p-4">
                <h1 className="sr-only">Cari peserta</h1>

                <form onSubmit={submit} role="search" className="flex gap-2">
                    <div className="relative flex-1">
                        <Label htmlFor="q" className="sr-only">
                            Cari nama atau kode agency
                        </Label>
                        <SearchIcon
                            className="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="q"
                            type="search"
                            autoComplete="off"
                            autoFocus
                            placeholder="Nama atau kode agency"
                            className="h-12 pl-11 text-base"
                            value={term}
                            onChange={(e) => setTerm(e.target.value)}
                        />
                    </div>
                    <Button
                        type="submit"
                        className="h-12 px-6 text-base font-bold"
                    >
                        Cari
                    </Button>
                </form>

                <BulkBookingActions
                    selection={selection}
                    endpoint="/checkin/bookings/bulk-check-in"
                    action="Check-in"
                    reload={['results']}
                />

                {results === null && (
                    <div className="brand-card flex flex-col items-center gap-3 p-8 text-center">
                        <UserSearch
                            className="size-12 text-gold-light"
                            aria-hidden="true"
                        />
                        <p className="text-lg font-semibold">
                            Cari peserta yang belum bisa dipindai
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Ketik minimal {min_query} huruf atau angka dari nama
                            atau kode agency.
                        </p>
                    </div>
                )}

                {results && results.data.length === 0 && (
                    <p
                        role="status"
                        className="brand-card p-6 text-center text-muted-foreground"
                    >
                        Tidak ada peserta yang cocok dengan &ldquo;{q}&rdquo;.
                    </p>
                )}

                {results && results.data.length > 0 && (
                    <>
                        <p className="text-sm text-muted-foreground">
                            {results.total} hasil
                        </p>
                        <ul className="space-y-3">
                            {results.data.map((row) => (
                                <ResultRow
                                    key={row.id}
                                    row={row}
                                    selection={selection}
                                />
                            ))}
                        </ul>
                        <nav
                            aria-label="Halaman"
                            className="flex items-center justify-between text-sm"
                        >
                            <span>
                                Halaman {results.current_page} dari{' '}
                                {results.last_page}
                            </span>
                            <span className="flex gap-2">
                                {results.prev_page_url && (
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="h-11 px-5"
                                    >
                                        <Link
                                            href={results.prev_page_url}
                                            preserveState
                                        >
                                            Sebelumnya
                                        </Link>
                                    </Button>
                                )}
                                {results.next_page_url && (
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="h-11 px-5"
                                    >
                                        <Link
                                            href={results.next_page_url}
                                            preserveState
                                        >
                                            Berikutnya
                                        </Link>
                                    </Button>
                                )}
                            </span>
                        </nav>
                    </>
                )}
            </div>
        </>
    );
}

Search.layout = (page: ReactNode) => <KioskLayout>{page}</KioskLayout>;
