import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { useOnline } from '@/hooks/use-online';
import { postJson } from '@/lib/http';

type Booking = { id: number; full_name: string; agency_code: string };
type Outcome = 'success' | 'skipped' | 'used' | 'cancelled' | 'invalid';

const BATCH_SIZE = 25;
const SKIPPED: Record<Exclude<Outcome, 'success'>, string> = {
    skipped: 'Status sudah berubah atau pemesanan tidak ditemukan',
    used: 'Sudah check-in',
    cancelled: 'Tiket dibatalkan',
    invalid: 'Tiket tidak dapat digunakan',
};

export function useBookingSelection(limit = BATCH_SIZE) {
    const [selected, setSelected] = useState<Booking[]>([]);
    const [busy, setBusy] = useState(false);

    function toggle(row: Booking) {
        setSelected((current) => {
            if (current.some(({ id }) => id === row.id)) {
                return current.filter(({ id }) => id !== row.id);
            }

            return current.length < limit ? [...current, row] : current;
        });
    }

    function select(rows: Booking[]) {
        setSelected((current) => {
            const ids = new Set(current.map(({ id }) => id));
            const available = rows.filter(({ id }) => !ids.has(id));

            return [...current, ...available.slice(0, limit - current.length)];
        });
    }

    function remove(ids: number[]) {
        const removed = new Set(ids);
        setSelected((current) => current.filter(({ id }) => !removed.has(id)));
    }

    return {
        selected,
        limit,
        busy,
        setBusy,
        toggle,
        select,
        remove,
        clear: () => setSelected([]),
    };
}

type Selection = ReturnType<typeof useBookingSelection>;

export function BookingCheckbox({
    row,
    selection,
    showLabel = false,
}: {
    row: Booking;
    selection: Selection;
    showLabel?: boolean;
}) {
    const checked = selection.selected.some(({ id }) => id === row.id);

    return (
        <label className="inline-flex min-h-12 min-w-10 items-center gap-2">
            <input
                type="checkbox"
                name="ids[]"
                value={row.id}
                checked={checked}
                disabled={
                    selection.busy ||
                    (!checked && selection.selected.length >= selection.limit)
                }
                onChange={() => selection.toggle(row)}
                className="size-5 accent-primary"
            />
            <span className={showLabel ? 'text-sm font-medium' : 'sr-only'}>
                Pilih
                <span className="sr-only">
                    {' '}
                    {row.full_name} ({row.agency_code})
                </span>
            </span>
        </label>
    );
}

export function BulkBookingActions({
    selection,
    endpoint,
    action,
    reload,
}: {
    selection: Selection;
    endpoint: string;
    action: string;
    reload: string[];
}) {
    const { selected, busy, setBusy, clear, toggle, remove, limit } = selection;
    const online = useOnline();
    const [confirming, setConfirming] = useState(false);
    const [summary, setSummary] = useState<{
        success: number;
        items: { id: number; name: string; reason: string }[];
    } | null>(null);
    const [error, setError] = useState('');

    async function submit(event: FormEvent) {
        event.preventDefault();
        if (busy || !online || !selected.length) return;

        setBusy(true);
        setSummary(null);
        setError('');

        const ids = selected.map(({ id }) => id);
        const results: { id: number; outcome: Outcome }[] = [];
        try {
            for (let index = 0; index < ids.length; index += BATCH_SIZE) {
                const batch = ids.slice(index, index + BATCH_SIZE);
                const { status, data } = await postJson<{
                    results: typeof results;
                }>(endpoint, { ids: batch });

                if (status !== 200 || data?.results?.length !== batch.length) {
                    throw new Error();
                }

                results.push(...data.results);
            }
        } catch {
            setError(
                'Pemesanan yang hasilnya belum dapat dipastikan tetap dipilih. Periksa status terbaru sebelum mencoba lagi.',
            );
        } finally {
            if (results.length > 0) {
                setSummary({
                    success: results.filter(
                        ({ outcome }) => outcome === 'success',
                    ).length,
                    items: results.flatMap(({ id, outcome }) => {
                        const row = selected.find((item) => item.id === id);
                        return !row
                            ? []
                            : [
                                  {
                                      id,
                                      name: `${row.full_name} (${row.agency_code})`,
                                      reason:
                                          outcome === 'success'
                                              ? 'Berhasil'
                                              : SKIPPED[outcome],
                                  },
                              ];
                    }),
                });
                remove(results.map(({ id }) => id));
            }
            setBusy(false);
            setConfirming(false);
            router.reload({ only: reload });
        }
    }

    return (
        <>
            {selected.length > 0 && (
                <div className="space-y-3 rounded-xl border bg-card p-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <p role="status" className="mr-auto text-sm">
                            {selected.length} dipilih (maks. {limit})
                        </p>
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={busy}
                            onClick={() => {
                                clear();
                                setConfirming(false);
                            }}
                        >
                            Hapus pilihan
                        </Button>
                        {!confirming && (
                            <Button
                                type="button"
                                disabled={!online}
                                onClick={() => setConfirming(true)}
                            >
                                {action} yang dipilih
                            </Button>
                        )}
                    </div>
                    {!online && (
                        <p role="alert" className="text-sm">
                            Tidak ada koneksi.
                        </p>
                    )}
                    {confirming && (
                        <form
                            action={endpoint}
                            method="post"
                            onSubmit={submit}
                            className="space-y-3 border-t pt-3"
                        >
                            <p className="font-medium">
                                {action} peserta berikut?
                            </p>
                            <ul className="max-h-48 space-y-1 overflow-y-auto text-sm">
                                {selected.map((row) => (
                                    <li
                                        key={row.id}
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <span>
                                            {row.full_name} ({row.agency_code})
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            disabled={busy}
                                            onClick={() => {
                                                toggle(row);
                                                if (selected.length === 1)
                                                    setConfirming(false);
                                            }}
                                        >
                                            Hapus
                                            <span className="sr-only">
                                                {' '}
                                                {row.full_name}
                                            </span>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    disabled={busy || !online}
                                >
                                    {busy
                                        ? 'Memproses…'
                                        : `Ya, ${action.toLowerCase()}`}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() => setConfirming(false)}
                                >
                                    Batal
                                </Button>
                            </div>
                        </form>
                    )}
                </div>
            )}
            {error && (
                <p
                    role="alert"
                    className="rounded-xl border bg-card p-3 text-sm"
                >
                    {error}
                </p>
            )}
            {summary && (
                <div className="rounded-xl border bg-card p-3 text-sm">
                    <p role="status">
                        {summary.success} berhasil,{' '}
                        {summary.items.length - summary.success} dilewati.
                    </p>
                    <details className="mt-2">
                        <summary className="cursor-pointer">
                            Lihat hasil per peserta
                        </summary>
                        <ul className="mt-2 list-inside list-disc">
                            {summary.items.map((item) => (
                                <li key={item.id}>
                                    {item.name} — {item.reason}
                                </li>
                            ))}
                        </ul>
                    </details>
                </div>
            )}
        </>
    );
}
