import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Ellipsis, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import { FlashNotice } from '@/components/flash-notice';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/app-layout';
import type { Flash } from '@/types/page';

type Agency = {
    code: string;
    full_name: string;
    level: string;
    memorial_director_name: string;
};
type Filters = { q: string; level: string; sort: string; dir: string };
type ImportResult =
    | {
          ok: true;
          added: number;
          changed: number;
          unchanged: number;
          duplicates: number;
      }
    | { ok: false; errors: string[] };

type Props = {
    agencies: {
        data: Agency[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    levels: string[];
    total: number;
    import: ImportResult | null;
    limits: { max_rows: number; max_mb: number };
};

const COLUMNS: [string, string][] = [
    ['agency_code', 'Kode'],
    ['full_name', 'Nama'],
    ['level', 'Level'],
    ['memorial_director_name', 'Nama Memorial Director'],
];

/** "Aksi" of one row: change it, or delete it right here after a confirmation (no need to open the detail first). */
function RowActions({ agency }: { agency: Agency }) {
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const who = `${agency.code} (${agency.full_name})`;

    function remove() {
        router.delete(`/admin/eligibility/${agency.code}`, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                setAsking(false);
            },
        });
    }

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Aksi untuk ${who}`}
                    >
                        <Ellipsis />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent>
                    <DropdownMenuItem asChild>
                        <Link href={`/admin/eligibility/${agency.code}/edit`}>
                            <Pencil aria-hidden="true" /> Ubah
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        destructive
                        onSelect={() => setAsking(true)}
                    >
                        <Trash2 aria-hidden="true" /> Hapus
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <AlertDialog open={asking} onOpenChange={setAsking}>
                <AlertDialogContent>
                    <AlertDialogTitle>Hapus {who}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Peserta ini tidak bisa lagi mendaftar gratis. Pemesanan
                        yang sudah ada tidak berubah.
                    </AlertDialogDescription>
                    <div className="flex justify-end gap-2">
                        <AlertDialogCancel asChild>
                            <Button type="button" variant="outline">
                                Batal
                            </Button>
                        </AlertDialogCancel>
                        <Button
                            type="button"
                            className="bg-destructive text-white hover:bg-destructive/90"
                            disabled={busy}
                            onClick={remove}
                        >
                            {busy ? 'Menghapus…' : 'Ya, hapus'}
                        </Button>
                    </div>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

export default function Index({
    agencies,
    filters,
    levels,
    total,
    import: result,
    limits,
}: Props) {
    const { flash, errors } = usePage<{
        flash: Flash;
        errors: Record<string, string>;
    }>().props;
    const [form, setForm] = useState(filters);
    const upload = useForm<{ file: File | null }>({ file: null });

    function visit(values: Partial<Filters>) {
        const query = Object.fromEntries(
            Object.entries({ ...form, ...values }).filter(([, v]) => v !== ''),
        );
        router.get('/admin/eligibility', query, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function sortBy(column: string) {
        const dir =
            filters.sort === column && filters.dir === 'asc' ? 'desc' : 'asc';
        visit({ sort: column, dir });
    }

    function submitImport(event: FormEvent) {
        event.preventDefault();
        upload.post('/admin/eligibility/import', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => upload.reset(),
        });
    }

    return (
        <>
            <Head title="Peserta Gratis" />
            <div className="space-y-8">
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-xl font-semibold">Peserta Gratis</h1>
                    <Button asChild>
                        <Link href="/admin/eligibility/create">
                            Tambah peserta
                        </Link>
                    </Button>
                </div>

                <FlashNotice message={flash.status} />

                <section className="panel space-y-3 p-5">
                    <h2 className="text-base font-semibold">
                        Impor dari Excel
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        File .xlsx dengan kolom <code>kode_agency</code>,{' '}
                        <code>nama_lengkap</code>, <code>level</code>, dan{' '}
                        <code>nama_memorial_director</code> (opsional). Maks.{' '}
                        {limits.max_mb} MB dan{' '}
                        {limits.max_rows.toLocaleString('id-ID')} baris.{' '}
                        <a
                            href="/admin/eligibility/template"
                            className="font-medium text-primary underline-offset-4 hover:underline"
                        >
                            Unduh templat
                        </a>
                    </p>
                    <details className="text-sm text-muted-foreground">
                        <summary className="cursor-pointer font-medium text-foreground">
                            Aturan impor
                        </summary>
                        <ul className="mt-2 list-disc space-y-1 pl-5">
                            <li>
                                Isi kode lengkap AZHR atau BASIC pada kolom kode
                                agency, termasuk angka 0 di depan.
                            </li>
                            <li>
                                Peserta baru ditambahkan, yang sudah ada
                                diperbarui.
                            </li>
                            <li>
                                Yang tidak ada di file{' '}
                                <strong>tidak dihapus</strong>.
                            </li>
                            <li>
                                Jika kode yang sama muncul beberapa kali, hanya
                                baris pertama yang dipakai.
                            </li>
                            <li>
                                Jika MD kosong atau berisi -, nama MD yang sudah
                                tersimpan tetap dipakai.
                            </li>
                            <li>
                                Jika ada kesalahan pada baris yang dipakai,
                                impor dibatalkan.
                            </li>
                        </ul>
                    </details>
                    <form
                        onSubmit={submitImport}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="file">File Excel (.xlsx)</Label>
                            <Input
                                id="file"
                                type="file"
                                accept=".xlsx"
                                aria-invalid={!!errors.file}
                                onChange={(e) =>
                                    upload.setData(
                                        'file',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </div>
                        <Button
                            type="submit"
                            disabled={upload.processing || !upload.data.file}
                        >
                            {upload.processing ? 'Mengimpor…' : 'Impor'}
                        </Button>
                    </form>
                    {errors.file && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.file}
                        </p>
                    )}

                    {result?.ok && (
                        <p
                            role="status"
                            className="rounded-lg border border-green-300 bg-green-50 p-3 text-sm text-green-900"
                        >
                            Impor selesai. <strong>{result.added}</strong>{' '}
                            ditambahkan, <strong>{result.changed}</strong>{' '}
                            diperbarui, <strong>{result.unchanged}</strong>{' '}
                            tidak berubah, dan{' '}
                            <strong>{result.duplicates ?? 0}</strong> baris
                            duplikat dilewati.
                        </p>
                    )}
                    {result && !result.ok && (
                        <div
                            role="alert"
                            className="space-y-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900"
                        >
                            <p className="font-medium">
                                Impor dibatalkan, tidak ada data yang berubah.
                                Perbaiki hal berikut lalu coba lagi:
                            </p>
                            <ul className="list-disc space-y-1 pl-5">
                                {result.errors.map((error, i) => (
                                    <li key={i}>{error}</li>
                                ))}
                            </ul>
                        </div>
                    )}
                </section>

                <section className="space-y-4">
                    <form
                        role="search"
                        onSubmit={(e) => {
                            e.preventDefault();
                            visit({});
                        }}
                        className="panel grid gap-4 p-4 sm:grid-cols-3"
                    >
                        <div className="space-y-2 sm:col-span-1">
                            <Label htmlFor="q">
                                Cari kode, nama, atau level
                            </Label>
                            <Input
                                id="q"
                                type="search"
                                value={form.q}
                                onChange={(e) =>
                                    setForm({ ...form, q: e.target.value })
                                }
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="level">Level</Label>
                            <NativeSelect
                                id="level"
                                value={form.level}
                                onChange={(e) =>
                                    setForm({ ...form, level: e.target.value })
                                }
                            >
                                <option value="">Semua</option>
                                {levels.map((level) => (
                                    <option key={level} value={level}>
                                        {level}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="flex items-end gap-2">
                            <Button type="submit">Terapkan</Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setForm({ ...filters, q: '', level: '' });
                                    router.get('/admin/eligibility');
                                }}
                            >
                                Atur ulang
                            </Button>
                        </div>
                    </form>

                    <p className="text-sm text-muted-foreground">
                        {agencies.total} dari {total} peserta
                    </p>

                    <div
                        className="panel relative overflow-x-auto"
                        role="region"
                        aria-label="Daftar peserta gratis"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-lg text-sm">
                            <thead className="bg-muted text-left">
                                <tr>
                                    {COLUMNS.map(([column, label]) => (
                                        <th
                                            key={column}
                                            scope="col"
                                            className="p-0"
                                            aria-sort={
                                                filters.sort === column
                                                    ? filters.dir === 'asc'
                                                        ? 'ascending'
                                                        : 'descending'
                                                    : 'none'
                                            }
                                        >
                                            <button
                                                type="button"
                                                onClick={() => sortBy(column)}
                                                className="w-full px-3 py-2 text-left font-medium hover:underline"
                                            >
                                                {label}
                                                {filters.sort === column &&
                                                    (filters.dir === 'asc'
                                                        ? ' ↑'
                                                        : ' ↓')}
                                            </button>
                                        </th>
                                    ))}
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right font-medium"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {agencies.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={COLUMNS.length + 1}
                                            className="p-6 text-center text-muted-foreground"
                                        >
                                            {total === 0
                                                ? 'Daftar masih kosong. Tambahkan peserta atau impor dari Excel.'
                                                : 'Tidak ada peserta yang cocok.'}
                                        </td>
                                    </tr>
                                )}
                                {agencies.data.map((a) => (
                                    <tr key={a.code} className="border-t">
                                        <td className="px-3 py-2 font-mono">
                                            {a.code}
                                        </td>
                                        <td className="px-3 py-2">
                                            {a.full_name}
                                        </td>
                                        <td className="px-3 py-2">{a.level}</td>
                                        <td className="px-3 py-2 wrap-anywhere">
                                            {a.memorial_director_name}
                                        </td>
                                        <td className="px-3 py-1 text-right">
                                            <RowActions agency={a} />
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
                            Halaman {agencies.current_page} dari{' '}
                            {agencies.last_page}
                        </span>
                        <span className="flex gap-2">
                            {agencies.prev_page_url && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={agencies.prev_page_url}
                                        preserveScroll
                                    >
                                        Sebelumnya
                                    </Link>
                                </Button>
                            )}
                            {agencies.next_page_url && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={agencies.next_page_url}
                                        preserveScroll
                                    >
                                        Berikutnya
                                    </Link>
                                </Button>
                            )}
                        </span>
                    </nav>
                </section>
            </div>
        </>
    );
}

Index.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
