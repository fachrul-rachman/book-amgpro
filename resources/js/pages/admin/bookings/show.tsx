import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';

import { ConfirmPanel } from '@/components/confirm-panel';
import { FlashNotice } from '@/components/flash-notice';
import { PaymentProofNote } from '@/components/payment-proof-note';
import type { PaymentProofReviewStatus } from '@/components/payment-proof-note';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import type { Flash } from '@/types/page';

type Booking = {
    id: number;
    agency_code: string;
    full_name: string;
    memorial_director_name: string;
    email: string;
    whatsapp_phone: string | null;
    whatsapp_opt_in: boolean;
    level: string;
    ticket: string;
    price_idr: number;
    status: string;
    status_label: string;
    created_at: string | null;
    has_proof: boolean;
    proof_review_status: PaymentProofReviewStatus | null;
    proof_review_amount_idr: number | null;
    sender_account_name: string | null;
    rejection_reason: string | null;
    cancellation_reason: string | null;
    checked_in_at: string | null;
    checked_in_by: string | null;
    check_in_method: string | null;
};

type Delivery = {
    id: number;
    kind_label: string;
    channel_label: string;
    recipient: string;
    status: string;
    status_label: string;
    attempts: number;
    error: string | null;
    sent_at: string | null;
};

type HistoryItem = {
    at: string | null;
    action: string;
    actor: string;
    detail: string | null;
};

type Props = {
    booking: Booking;
    deliveries: Delivery[];
    history: HistoryItem[];
    whatsapp_enabled: boolean;
};

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid grid-cols-[8rem_1fr] gap-2 py-1">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="min-w-0 break-words">{children}</dd>
        </div>
    );
}

export default function Show({
    booking,
    deliveries,
    history,
    whatsapp_enabled,
}: Props) {
    const { flash, errors } = usePage<{
        flash: Flash;
        errors: Record<string, string>;
    }>().props;
    const base = `/admin/bookings/${booking.id}`;
    const directorName =
        booking.memorial_director_name === '-'
            ? ''
            : booking.memorial_director_name;
    const whatsappPhone = booking.whatsapp_phone ?? '';
    const form = useForm({
        full_name: booking.full_name,
        memorial_director_name: directorName,
        email: booking.email,
        whatsapp_phone: whatsappPhone,
        remove_whatsapp: false,
    });
    const canResend = ['approved', 'checked_in'].includes(booking.status);

    function save(event: FormEvent) {
        event.preventDefault();
        form.transform(
            ({ memorial_director_name, whatsapp_phone, ...data }) => ({
                ...data,
                ...(memorial_director_name !== directorName && {
                    memorial_director_name,
                }),
                ...(whatsapp_phone !== whatsappPhone && { whatsapp_phone }),
            }),
        );
        form.patch(base, {
            preserveScroll: true,
            onSuccess: () => form.setData('remove_whatsapp', false),
        });
    }

    return (
        <>
            <Head title={`Pemesanan ${booking.agency_code}`} />
            <div className="space-y-6">
                <div>
                    <Link
                        href="/admin/bookings"
                        className="text-sm font-medium text-primary underline-offset-4 hover:underline"
                    >
                        ← Kembali ke daftar
                    </Link>
                    <h1 className="mt-2 text-xl font-semibold">
                        {booking.agency_code} · {booking.full_name}
                    </h1>
                </div>

                <FlashNotice message={flash.status} />

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="space-y-6">
                        <dl className="panel p-5 text-sm">
                            <h2 className="mb-2 text-base font-semibold">
                                Detail pemesanan
                            </h2>
                            <Row label="Status">
                                <StatusBadge
                                    status={booking.status}
                                    label={booking.status_label}
                                />
                            </Row>
                            <Row label="Jenis tiket">{booking.ticket}</Row>
                            <Row label="Harga">
                                {formatRupiah(booking.price_idr)}
                            </Row>
                            <Row label="Level">{booking.level}</Row>
                            <Row label="Nama Memorial Director">
                                {booking.memorial_director_name}
                            </Row>
                            <Row label="Waktu daftar">{booking.created_at}</Row>
                            {booking.whatsapp_phone && (
                                <Row label="Nomor WhatsApp">
                                    {booking.whatsapp_phone}
                                </Row>
                            )}
                            {booking.rejection_reason && (
                                <Row label="Alasan ditolak">
                                    {booking.rejection_reason}
                                </Row>
                            )}
                            {booking.cancellation_reason && (
                                <Row label="Alasan batal">
                                    {booking.cancellation_reason}
                                </Row>
                            )}
                            {booking.checked_in_at && (
                                <Row label="Check-in">
                                    {booking.checked_in_at}
                                    {booking.checked_in_by &&
                                        ` oleh ${booking.checked_in_by}`}
                                    {booking.check_in_method &&
                                        ` (${booking.check_in_method})`}
                                </Row>
                            )}
                        </dl>

                        <form onSubmit={save} className="panel space-y-4 p-5">
                            <h2 className="text-base font-semibold">
                                Koreksi data peserta
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Kode agency dan harga tidak bisa diubah.
                            </p>
                            <div className="space-y-2">
                                <Label htmlFor="full_name">Nama lengkap</Label>
                                <Input
                                    id="full_name"
                                    value={form.data.full_name}
                                    aria-invalid={!!form.errors.full_name}
                                    onChange={(e) =>
                                        form.setData(
                                            'full_name',
                                            e.target.value,
                                        )
                                    }
                                />
                                {form.errors.full_name && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.full_name}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="memorial_director_name">
                                    Nama Memorial Director
                                </Label>
                                <Input
                                    id="memorial_director_name"
                                    value={form.data.memorial_director_name}
                                    maxLength={255}
                                    required={directorName !== ''}
                                    aria-invalid={
                                        !!form.errors.memorial_director_name
                                    }
                                    aria-describedby="director_name_error"
                                    onChange={(e) =>
                                        form.setData(
                                            'memorial_director_name',
                                            e.target.value,
                                        )
                                    }
                                />
                                {form.errors.memorial_director_name && (
                                    <p
                                        id="director_name_error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.memorial_director_name}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="email">Email</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    aria-invalid={!!form.errors.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                />
                                {form.errors.email && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.email}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="whatsapp_phone">
                                    Nomor WhatsApp
                                </Label>
                                <Input
                                    id="whatsapp_phone"
                                    type="tel"
                                    autoComplete="off"
                                    maxLength={40}
                                    value={form.data.whatsapp_phone}
                                    required={whatsappPhone !== ''}
                                    aria-invalid={!!form.errors.whatsapp_phone}
                                    aria-describedby="whatsapp_phone_error"
                                    onChange={(e) =>
                                        form.setData(
                                            'whatsapp_phone',
                                            e.target.value,
                                        )
                                    }
                                />
                                {form.errors.whatsapp_phone && (
                                    <p
                                        id="whatsapp_phone_error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.whatsapp_phone}
                                    </p>
                                )}
                            </div>
                            {booking.whatsapp_opt_in && (
                                <label className="flex min-h-12 items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="remove_whatsapp"
                                        className="size-5 accent-primary"
                                        checked={form.data.remove_whatsapp}
                                        onChange={(event) =>
                                            form.setData(
                                                'remove_whatsapp',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Hentikan pengiriman WhatsApp atas permintaan
                                    peserta
                                </label>
                            )}
                            <Button type="submit" disabled={form.processing}>
                                Simpan koreksi
                            </Button>
                        </form>
                    </section>

                    <section className="space-y-6">
                        <div className="panel space-y-2 p-5">
                            <h2 className="text-base font-semibold">
                                Bukti transfer
                            </h2>
                            {booking.price_idr > 0 && (
                                <dl className="space-y-1 pb-2 text-sm">
                                    <dt className="text-muted-foreground">
                                        Nama pemilik rekening pengirim
                                    </dt>
                                    <dd className="font-medium wrap-anywhere">
                                        {booking.sender_account_name ?? '-'}
                                    </dd>
                                </dl>
                            )}
                            {booking.proof_review_status && (
                                <div className="space-y-2 rounded-md border bg-muted/35 p-3">
                                    <h3 className="text-sm font-medium">
                                        Hasil pemeriksaan
                                    </h3>
                                    <PaymentProofNote
                                        status={booking.proof_review_status}
                                    />
                                    {booking.proof_review_status !==
                                        'queued' && (
                                        <dl className="text-sm">
                                            <Row label="Nominal tagihan">
                                                {formatRupiah(
                                                    booking.price_idr,
                                                )}
                                            </Row>
                                            <Row label="Nominal terbaca">
                                                {booking.proof_review_amount_idr ===
                                                null
                                                    ? '—'
                                                    : formatRupiah(
                                                          booking.proof_review_amount_idr,
                                                      )}
                                            </Row>
                                        </dl>
                                    )}
                                </div>
                            )}
                            {booking.has_proof ? (
                                <a
                                    href={`${base}/proof`}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <img
                                        src={`${base}/proof`}
                                        alt={`Bukti transfer ${booking.agency_code}`}
                                        className="max-h-96 w-auto rounded-md border"
                                    />
                                </a>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Tidak ada bukti transfer (pendaftaran
                                    gratis).
                                </p>
                            )}
                            <p className="text-sm text-muted-foreground">
                                Cocokkan nominal dan nama pengirim dengan mutasi
                                rekening Anda sebelum menyetujui.
                            </p>
                        </div>

                        <div className="panel space-y-3 p-5">
                            <h2 className="text-base font-semibold">
                                Tindakan
                            </h2>
                            {errors.action && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {errors.action}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {booking.status === 'pending' && (
                                    <>
                                        <ConfirmPanel
                                            label="Setujui"
                                            warning={`Pembayaran sudah Anda cocokkan dengan mutasi rekening? QR akan dikirim lewat email${whatsapp_enabled && booking.whatsapp_opt_in ? ' dan WhatsApp' : ''}.`}
                                            confirmLabel="Ya, setujui"
                                            success
                                            url={`${base}/approve`}
                                        />
                                        <ConfirmPanel
                                            label="Tolak"
                                            warning="Pemesanan ditolak dan kode agency dilepas. Alasan dikirim ke email peserta."
                                            confirmLabel="Tolak pemesanan"
                                            url={`${base}/reject`}
                                            reason
                                            destructive
                                            error={errors.reason}
                                        />
                                    </>
                                )}
                                {booking.status === 'approved' && (
                                    <ConfirmPanel
                                        label="Batalkan tiket"
                                        warning="QR tidak akan berlaku lagi dan kode agency dilepas. Pembatalan tidak mengembalikan uang: pengembalian dana dilakukan di luar aplikasi."
                                        confirmLabel="Batalkan tiket"
                                        url={`${base}/cancel`}
                                        reason
                                        destructive
                                        error={errors.reason}
                                    />
                                )}
                                {canResend && (
                                    <ConfirmPanel
                                        label="Kirim ulang tiket"
                                        warning={`QR yang sama dikirim lagi ke ${booking.email}${whatsapp_enabled && booking.whatsapp_opt_in ? ` dan WhatsApp ${booking.whatsapp_phone}` : ''}.`}
                                        confirmLabel="Kirim ulang"
                                        url={`${base}/resend`}
                                    />
                                )}
                                {booking.status === 'rejected' && (
                                    <p className="text-sm text-muted-foreground">
                                        Pemesanan ini sudah ditolak.
                                    </p>
                                )}
                                {booking.status === 'cancelled' && (
                                    <p className="text-sm text-muted-foreground">
                                        Tiket ini sudah dibatalkan.
                                    </p>
                                )}
                                {booking.status === 'checked_in' && (
                                    <ConfirmPanel
                                        label="Batalkan check-in"
                                        warning="Hanya untuk check-in yang salah. Tiket kembali berstatus Disetujui dan QR yang sama bisa dipakai lagi. Siapa dan kapan check-in semula tetap tercatat di riwayat."
                                        confirmLabel="Batalkan check-in"
                                        url={`${base}/undo-check-in`}
                                        reason
                                        destructive
                                        error={errors.reason}
                                    />
                                )}
                            </div>
                        </div>
                    </section>
                </div>

                <section className="space-y-2">
                    <h2 className="text-base font-semibold">
                        Riwayat pengiriman
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Status diterima berarti layanan pengiriman sudah
                        menerima pesan. Peserta masih perlu memeriksa kotak
                        masuknya.
                    </p>
                    <div className="panel relative overflow-x-auto">
                        <table className="w-full min-w-[34rem] text-sm">
                            <thead className="bg-muted text-left">
                                <tr>
                                    <th scope="col" className="px-3 py-2">
                                        Pesan
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Tujuan
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Status
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Percobaan
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {deliveries.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="p-4 text-center text-muted-foreground"
                                        >
                                            Belum ada pesan untuk pemesanan ini.
                                        </td>
                                    </tr>
                                )}
                                {deliveries.map((d) => (
                                    <tr key={d.id} className="border-t">
                                        <td className="px-3 py-2">
                                            {d.kind_label}
                                            <span className="block text-muted-foreground">
                                                {d.channel_label}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2">
                                            {d.recipient}
                                        </td>
                                        <td className="px-3 py-2">
                                            {d.status_label}
                                            {d.error && (
                                                <span className="block text-muted-foreground">
                                                    Kode: {d.error}
                                                </span>
                                            )}
                                            {d.sent_at && (
                                                <span className="block text-muted-foreground">
                                                    {d.sent_at}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            {d.attempts}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="space-y-2">
                    <h2 className="text-base font-semibold">Riwayat</h2>
                    <ol className="space-y-2 text-sm">
                        {history.map((h, i) => (
                            <li key={i} className="panel p-3">
                                <div className="font-medium">{h.action}</div>
                                <div className="text-muted-foreground">
                                    {h.at} · {h.actor}
                                </div>
                                {h.detail && <div>{h.detail}</div>}
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        </>
    );
}

Show.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
