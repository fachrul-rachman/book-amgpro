import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import {
    BookingCheckbox,
    BulkBookingActions,
    useBookingSelection,
} from '@/components/bulk-booking-actions';
import { DateRangePicker } from '@/components/date-range-picker';
import { PaymentProofNote } from '@/components/payment-proof-note';
import type { PaymentProofReviewStatus } from '@/components/payment-proof-note';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';

type Row = {
    id: number;
    agency_code: string;
    full_name: string;
    memorial_director_name: string;
    email: string;
    ticket: string;
    level: string;
    price_idr: number;
    status: string;
    status_label: string;
    proof_review_status: PaymentProofReviewStatus | null;
    created_at: string | null;
};

type Option = { value: string; label: string };

type Filters = {
    q: string;
    status: string;
    ticket: string;
    level: string;
    from: string;
    to: string;
    sort: string;
    dir: string;
};

type Props = {
    bookings: {
        data: Row[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    options: { statuses: Option[]; tickets: Option[]; levels: string[] };
};

const COLUMNS: [string | null, string][] = [
    ['created_at', 'Waktu daftar'],
    ['agency_code', 'Kode'],
    ['full_name', 'Nama'],
    [null, 'Nama Memorial Director'],
    ['price_idr', 'Harga'],
    ['status', 'Status'],
];

const FILTER_KEYS = ['q', 'status', 'ticket', 'level', 'from', 'to'] as const;

export default function Index({ bookings, filters, options }: Props) {
    const selection = useBookingSelection(50);
    const pending = bookings.data.filter(({ status }) => status === 'pending');
    const selectedIds = new Set(selection.selected.map(({ id }) => id));
    const selectedOnPage = pending.filter(({ id }) => selectedIds.has(id));
    const pageSelected =
        pending.length > 0 && selectedOnPage.length === pending.length;
    const atLimit = selection.selected.length >= selection.limit;
    const clearPage = pageSelected || (atLimit && selectedOnPage.length > 0);
    const pageSelectionLabel = clearPage
        ? 'Batalkan pilihan pemesanan menunggu di halaman ini'
        : 'Pilih semua pemesanan menunggu di halaman ini';
    const [form, setForm] = useState(filters);
    const latest = useRef(form);
    const typing = useRef<number | undefined>(undefined);
    latest.current = form;

    useEffect(() => () => window.clearTimeout(typing.current), []);

    // Filters apply as soon as they change; there is no "apply" button.
    function visit(values: Partial<Filters>) {
        const merged = { ...latest.current, ...values };
        setForm(merged);
        router.get(
            '/admin/bookings',
            Object.fromEntries(
                Object.entries(merged).filter(([, v]) => v !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function search(value: string) {
        setForm({ ...form, q: value });
        window.clearTimeout(typing.current);
        typing.current = window.setTimeout(() => visit({ q: value }), 400);
    }

    function submitSearch(event: FormEvent) {
        event.preventDefault();
        window.clearTimeout(typing.current);
        visit({});
    }

    function reset() {
        const cleared = {
            ...filters,
            q: '',
            status: '',
            ticket: '',
            level: '',
            from: '',
            to: '',
        };
        setForm(cleared);
        router.get(
            '/admin/bookings',
            {},
            { replace: true, preserveState: true },
        );
    }

    function sortBy(column: string) {
        const dir =
            filters.sort === column && filters.dir === 'asc' ? 'desc' : 'asc';
        visit({ sort: column, dir });
    }

    const active = FILTER_KEYS.some((key) => form[key] !== '');

    return (
        <>
            <Head title="Pemesanan" />
            <div className="space-y-5">
                <h1 className="text-xl font-semibold">Pemesanan</h1>

                <div className="panel flex flex-wrap items-center gap-2 p-3">
                    <form
                        role="search"
                        onSubmit={submitSearch}
                        className="relative min-w-full flex-1 sm:min-w-56"
                    >
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            type="search"
                            aria-label="Cari kode, nama, atau email"
                            placeholder="Cari kode, nama, atau email"
                            className="h-9 pl-9"
                            value={form.q}
                            onChange={(e) => search(e.target.value)}
                        />
                    </form>
                    <NativeSelect
                        aria-label="Status"
                        className="w-[calc(50%-0.25rem)] sm:w-auto"
                        value={form.status}
                        onChange={(e) => visit({ status: e.target.value })}
                    >
                        <option value="">Semua status</option>
                        {options.statuses.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label="Jenis tiket"
                        className="w-[calc(50%-0.25rem)] sm:w-auto"
                        value={form.ticket}
                        onChange={(e) => visit({ ticket: e.target.value })}
                    >
                        <option value="">Semua jenis tiket</option>
                        {options.tickets.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label="Level"
                        className="w-[calc(50%-0.25rem)] sm:w-auto"
                        value={form.level}
                        onChange={(e) => visit({ level: e.target.value })}
                    >
                        <option value="">Semua level</option>
                        {options.levels.map((level) => (
                            <option key={level} value={level}>
                                {level}
                            </option>
                        ))}
                    </NativeSelect>
                    <DateRangePicker
                        label="Tanggal daftar"
                        className="h-9 w-[calc(50%-0.25rem)] justify-start bg-card sm:w-auto"
                        value={{ from: form.from, to: form.to }}
                        onChange={({ from, to }) => visit({ from, to })}
                    />
                    {active && (
                        <Button type="button" variant="ghost" onClick={reset}>
                            Atur ulang
                        </Button>
                    )}
                </div>

                <p className="text-sm text-muted-foreground">
                    {bookings.total} pemesanan
                </p>

                <BulkBookingActions
                    selection={selection}
                    endpoint="/admin/bookings/bulk-approve"
                    action="Setujui"
                    reload={['bookings', 'pending_count']}
                />

                <div
                    className="panel relative overflow-x-auto"
                    role="region"
                    aria-label="Daftar pemesanan"
                    tabIndex={0}
                >
                    <table className="w-full min-w-[52rem] text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th scope="col" className="pl-3">
                                    <label
                                        className="inline-flex min-h-12 min-w-11 items-center"
                                        title={pageSelectionLabel}
                                    >
                                        <input
                                            ref={(input) => {
                                                if (input) {
                                                    input.indeterminate =
                                                        !pageSelected &&
                                                        selectedOnPage.length >
                                                            0;
                                                }
                                            }}
                                            type="checkbox"
                                            checked={pageSelected}
                                            disabled={
                                                selection.busy ||
                                                pending.length === 0 ||
                                                (atLimit && !clearPage)
                                            }
                                            onChange={() => {
                                                if (clearPage) {
                                                    selection.remove(
                                                        selectedOnPage.map(
                                                            ({ id }) => id,
                                                        ),
                                                    );
                                                } else {
                                                    selection.select(pending);
                                                }
                                            }}
                                            className="size-5 accent-primary"
                                        />
                                        <span className="sr-only">
                                            {pageSelectionLabel}
                                        </span>
                                    </label>
                                </th>
                                {COLUMNS.map(([column, label]) => (
                                    <th
                                        key={label}
                                        scope="col"
                                        aria-sort={
                                            filters.sort === column
                                                ? filters.dir === 'asc'
                                                    ? 'ascending'
                                                    : 'descending'
                                                : undefined
                                        }
                                        className={
                                            column === null
                                                ? 'px-3 py-2.5 font-medium'
                                                : 'p-0'
                                        }
                                    >
                                        {column === null ? (
                                            label
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => sortBy(column)}
                                                className="w-full px-3 py-2.5 text-left font-medium hover:underline"
                                            >
                                                {label}
                                                {filters.sort === column &&
                                                    (filters.dir === 'asc'
                                                        ? ' ↑'
                                                        : ' ↓')}
                                            </button>
                                        )}
                                    </th>
                                ))}
                                <th scope="col" className="px-3 py-2">
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {bookings.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={COLUMNS.length + 2}
                                        className="p-6 text-center text-muted-foreground"
                                    >
                                        Tidak ada pemesanan yang cocok.
                                    </td>
                                </tr>
                            )}
                            {bookings.data.map((b) => (
                                <tr
                                    key={b.id}
                                    className="border-t hover:bg-muted/40"
                                >
                                    <td className="pl-3">
                                        {(b.status === 'pending' ||
                                            selectedIds.has(b.id)) && (
                                            <BookingCheckbox
                                                row={b}
                                                selection={selection}
                                            />
                                        )}
                                    </td>
                                    <td className="px-3 py-2">
                                        {b.created_at}
                                    </td>
                                    <td className="px-3 py-2 font-mono">
                                        {b.agency_code}
                                    </td>
                                    <td className="px-3 py-2">
                                        <div>{b.full_name}</div>
                                        <div className="text-muted-foreground">
                                            {b.email}
                                        </div>
                                    </td>
                                    <td className="px-3 py-2 wrap-anywhere">
                                        {b.memorial_director_name}
                                    </td>
                                    <td className="px-3 py-2">
                                        <div>{formatRupiah(b.price_idr)}</div>
                                        <div className="text-muted-foreground">
                                            {b.ticket}
                                        </div>
                                    </td>
                                    <td className="px-3 py-2">
                                        <StatusBadge
                                            status={b.status}
                                            label={b.status_label}
                                        />
                                        {b.proof_review_status &&
                                            b.proof_review_status !==
                                                'matched' && (
                                                <div className="mt-1 min-w-32">
                                                    <PaymentProofNote
                                                        status={
                                                            b.proof_review_status
                                                        }
                                                    />
                                                </div>
                                            )}
                                    </td>
                                    <td className="px-3 py-2 text-right">
                                        <Link
                                            href={`/admin/bookings/${b.id}`}
                                            className="font-medium text-primary underline-offset-4 hover:underline"
                                        >
                                            Buka
                                            <span className="sr-only">
                                                {' '}
                                                {b.agency_code}
                                            </span>
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <nav
                    aria-label="Halaman"
                    className="flex items-center justify-between text-sm"
                >
                    <span>
                        Halaman {bookings.current_page} dari{' '}
                        {bookings.last_page}
                    </span>
                    <span className="flex gap-2">
                        {bookings.prev_page_url ? (
                            <Button asChild variant="outline">
                                <Link
                                    href={bookings.prev_page_url}
                                    preserveState
                                    preserveScroll
                                >
                                    Sebelumnya
                                </Link>
                            </Button>
                        ) : null}
                        {bookings.next_page_url ? (
                            <Button asChild variant="outline">
                                <Link
                                    href={bookings.next_page_url}
                                    preserveState
                                    preserveScroll
                                >
                                    Berikutnya
                                </Link>
                            </Button>
                        ) : null}
                    </span>
                </nav>
            </div>
        </>
    );
}

Index.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
