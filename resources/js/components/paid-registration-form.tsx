import { CircleAlert, ImagePlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ChangeEvent, FormEvent } from 'react';

import { CopyButton } from '@/components/copy-button';
import { StepCard } from '@/components/step-card';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { isMemorialDirectorName } from '@/hooks/use-registration-form';
import type { RegistrationForm } from '@/hooks/use-registration-form';
import { isEmail } from '@/lib/email';
import { formatRupiah } from '@/lib/format';
import type { Phase } from '@/types/page';

export type Bank = {
    name: string | null;
    account_number: string | null;
    account_holder: string | null;
};

const MAX_PROOF_BYTES = 4 * 1024 * 1024;
const SENDER_NAME_ERROR = 'Masukkan nama pemilik rekening pengirim.';

function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-sm text-destructive">
            {message}
        </p>
    ) : null;
}

/** Step 2 for any other code while a paid phase is open: transfer details, proof of payment and submit. */
export function PaidRegistrationForm({
    form,
    phase,
    bank,
    siteKey,
    contactReady,
}: {
    form: RegistrationForm;
    phase: Phase;
    bank: Bank;
    siteKey: string | null;
    contactReady: boolean;
}) {
    const [resetSignal, setResetSignal] = useState(0);
    const [proofError, setProofError] = useState<string | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const { data, setData, post, processing, errors, transform } = form;

    useEffect(() => {
        if (!data.proof) {
            setPreview(null);

            return;
        }

        const url = URL.createObjectURL(data.proof);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [data.proof]);

    function pickProof(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0] ?? null;
        setProofError(null);

        if (file && file.size > MAX_PROOF_BYTES) {
            setProofError('Ukuran bukti transfer maksimal 4 MB.');
            event.target.value = '';

            return;
        }

        setData('proof', file);
    }

    const proofMessage = proofError ?? errors.proof;
    const senderName = data.sender_account_name.trim();
    const senderNameValid = senderName !== '' && senderName !== '-';
    const senderNameError = errors.sender_account_name;
    // The same conditions as the button: Enter in a field must not get around them.
    const canSubmit =
        !processing &&
        contactReady &&
        senderNameValid &&
        data.proof !== null &&
        data.turnstile_token !== '' &&
        data.full_name.trim() !== '' &&
        isMemorialDirectorName(data.memorial_director_name) &&
        isEmail(data.email);

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!canSubmit) {
            return;
        }

        // The free path may have narrowed the payload earlier: send everything here.
        transform((d) => d);
        post('/register', {
            forceFormData: true,
            preserveScroll: true,
            // A Turnstile token works once: always ask for a new one after an answer.
            onError: () => setResetSignal((n) => n + 1),
        });
    }

    // Only digits are copied: a transfer app does not want spaces or dashes.
    const accountDigits = (bank.account_number ?? '').replace(/\D/g, '');
    const transferNote = `${data.agency_prefix}${data.agency_suffix} - ${data.full_name.trim()}`;

    return (
        <form onSubmit={submit} noValidate>
            <StepCard step={2} title="Transfer dan unggah bukti" focusOnMount>
                {errors.phase && (
                    <p role="alert" className="mb-5 text-sm text-destructive">
                        {errors.phase}
                    </p>
                )}
                <dl className="space-y-4 sm:space-y-5">
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Total yang ditransfer
                        </dt>
                        <dd className="mt-1 flex items-center justify-between gap-3">
                            <span className="text-3xl font-extrabold text-gold-light select-all">
                                {formatRupiah(phase.price_idr)}
                            </span>
                            <CopyButton
                                value={String(phase.price_idr)}
                                what="nominal transfer"
                            />
                        </dd>
                    </div>
                    <div className="border-t pt-4 sm:pt-5">
                        <dt className="text-sm text-muted-foreground">
                            Rekening tujuan
                        </dt>
                        <dd className="mt-1 space-y-1">
                            <p className="font-medium">{bank.name}</p>
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-2xl font-bold tracking-wider tabular-nums select-all">
                                    {bank.account_number}
                                </span>
                                {accountDigits && (
                                    <CopyButton
                                        value={accountDigits}
                                        what="nomor rekening"
                                    />
                                )}
                            </div>
                            <p className="text-sm text-muted-foreground">
                                a.n. {bank.account_holder}
                            </p>
                        </dd>
                    </div>
                </dl>
                <section
                    aria-labelledby="transfer-note-title"
                    className="mt-5 space-y-3 rounded-xl border border-gold-light/60 bg-gold-light/10 p-4 sm:mt-6"
                >
                    <h3
                        id="transfer-note-title"
                        className="flex items-center gap-2 font-bold text-gold-light"
                    >
                        <CircleAlert
                            className="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        Catatan transfer wajib diisi
                    </h3>
                    <p className="text-sm">
                        Tulis kode agency dan nama agen di kolom catatan saat
                        transfer.
                    </p>
                    <div className="flex items-center justify-between gap-3">
                        <p className="min-w-0 font-semibold wrap-anywhere select-all">
                            {transferNote}
                        </p>
                        <CopyButton
                            value={transferNote}
                            what="catatan transfer"
                        />
                    </div>
                </section>
                <div className="mt-4 space-y-5 border-t pt-4 sm:mt-6 sm:pt-6">
                    <div className="space-y-2">
                        <Label htmlFor="sender_account_name">
                            Nama pemilik rekening pengirim
                        </Label>
                        <Input
                            id="sender_account_name"
                            name="sender_account_name"
                            className="h-11"
                            required
                            maxLength={255}
                            value={data.sender_account_name}
                            aria-invalid={!!senderNameError}
                            aria-describedby={
                                senderNameError
                                    ? 'sender_account_hint sender_account_error'
                                    : 'sender_account_hint'
                            }
                            onChange={(event) => {
                                setData(
                                    'sender_account_name',
                                    event.target.value,
                                );
                                form.clearErrors('sender_account_name');
                            }}
                            onBlur={() => {
                                if (!senderNameValid) {
                                    form.setError(
                                        'sender_account_name',
                                        SENDER_NAME_ERROR,
                                    );
                                }
                            }}
                        />
                        <p
                            id="sender_account_hint"
                            className="text-sm text-muted-foreground"
                        >
                            Isi nama pengirim sesuai yang tercantum pada bukti
                            transfer.
                        </p>
                        <FieldError
                            id="sender_account_error"
                            message={senderNameError}
                        />
                    </div>
                    <div className="space-y-2">
                        <label
                            htmlFor="proof"
                            className="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-primary/40 bg-muted/40 p-5 text-center transition-colors hover:bg-muted has-focus-visible:border-primary has-focus-visible:ring-3 has-focus-visible:ring-ring/50 has-[input[aria-invalid=true]]:border-destructive"
                        >
                            <input
                                id="proof"
                                type="file"
                                accept="image/jpeg,image/png"
                                className="sr-only"
                                aria-describedby="proof_hint proof_error"
                                aria-invalid={!!proofMessage}
                                onChange={pickProof}
                            />
                            {preview ? (
                                <img
                                    src={preview}
                                    alt="Pratinjau bukti transfer"
                                    className="max-h-56 w-auto rounded-lg border"
                                />
                            ) : (
                                <ImagePlus
                                    className="size-8 text-gold-light"
                                    aria-hidden="true"
                                />
                            )}
                            <span className="font-medium">
                                Unggah bukti transfer
                            </span>
                            <span
                                id="proof_hint"
                                className="text-sm text-muted-foreground"
                            >
                                {data.proof
                                    ? `${data.proof.name}. Ketuk untuk mengganti.`
                                    : 'Ketuk untuk memilih foto. JPG atau PNG, maksimal 4 MB.'}
                            </span>
                        </label>
                        <FieldError id="proof_error" message={proofMessage} />
                    </div>

                    <div className="space-y-2">
                        {siteKey ? (
                            <Turnstile
                                siteKey={siteKey}
                                action="register"
                                resetSignal={resetSignal}
                                onToken={(token) =>
                                    setData('turnstile_token', token)
                                }
                            />
                        ) : (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                Verifikasi keamanan belum dikonfigurasi. Hubungi
                                panitia.
                            </p>
                        )}
                        <FieldError
                            id="turnstile_error"
                            message={errors.turnstile_token}
                        />
                    </div>

                    <div className="space-y-2">
                        <Button
                            type="submit"
                            className="h-12 w-full text-base font-bold shadow-[0_0_30px_-8px_rgb(245_185_28/0.7)]"
                            disabled={!canSubmit}
                        >
                            {processing ? 'Mengirim…' : 'Kirim pendaftaran'}
                        </Button>
                        {!canSubmit && !processing && (
                            <p className="text-center text-sm text-muted-foreground">
                                {data.full_name.trim() !== '' && !contactReady
                                    ? 'Periksa data kontak di langkah 1.'
                                    : !isEmail(data.email)
                                      ? 'Lengkapi nama dan email yang benar di langkah 1 untuk mengirim.'
                                      : !senderNameValid
                                        ? 'Isi nama pemilik rekening pengirim untuk mengirim.'
                                        : 'Pilih bukti transfer dan tunggu verifikasi keamanan selesai untuk mengirim.'}
                            </p>
                        )}
                    </div>
                </div>
            </StepCard>
        </form>
    );
}
