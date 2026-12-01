import { Head, useForm } from '@inertiajs/react';
import { Clock, ImagePlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ChangeEvent, FormEvent, ReactNode } from 'react';

import { AgencyCodeInput } from '@/components/agency-code-input';
import { CopyButton } from '@/components/copy-button';
import { FreeRegistrationForm } from '@/components/free-registration-form';
import { Pill, StepCard } from '@/components/step-card';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '@/layouts/public-layout';
import { formatRupiah } from '@/lib/format';
import type { Phase } from '@/types/page';

type Props = {
    event: { name: string | null; banner_url: string | null };
    phase: Phase | null;
    bank: {
        name: string | null;
        account_number: string | null;
        account_holder: string | null;
    } | null;
    turnstile_site_key: string | null;
};

const MAX_PROOF_BYTES = 4 * 1024 * 1024;

function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-sm text-destructive">
            {message}
        </p>
    ) : null;
}

export default function Show({
    event,
    phase,
    bank,
    turnstile_site_key,
}: Props) {
    const title = event.name ?? 'Pendaftaran Acara';

    return (
        <>
            <Head title={title} />

            <section className="space-y-5 text-center">
                {event.banner_url && (
                    <img
                        src={event.banner_url}
                        alt={`Banner ${title}`}
                        className="h-auto w-full rounded-2xl border border-primary/40 shadow-[0_0_60px_-15px_rgb(245_185_28/0.45)]"
                    />
                )}
                <h1 className="bg-linear-to-b from-[#fff3b0] via-gold-light to-[#e39a0a] bg-clip-text text-3xl font-extrabold tracking-tight text-balance text-transparent sm:text-4xl">
                    {title}
                </h1>
                {phase && <Pill>Pendaftaran {phase.label}</Pill>}
            </section>

            {phase === null && (
                <section className="brand-card space-y-2 p-8 text-center">
                    <Clock
                        className="mx-auto size-9 text-gold-light"
                        aria-hidden="true"
                    />
                    <p className="text-lg font-semibold">
                        Pendaftaran sedang ditutup.
                    </p>
                    <p className="text-muted-foreground">
                        Silakan kembali lagi nanti.
                    </p>
                </section>
            )}

            {phase?.paid && bank && (
                <RegistrationForm
                    phase={phase}
                    bank={bank}
                    siteKey={turnstile_site_key}
                />
            )}
            {phase && !phase.paid && (
                <FreeRegistrationForm
                    phase={phase}
                    siteKey={turnstile_site_key}
                />
            )}
        </>
    );
}

Show.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;

function RegistrationForm({
    phase,
    bank,
    siteKey,
}: {
    phase: Phase;
    bank: NonNullable<Props['bank']>;
    siteKey: string | null;
}) {
    const [resetSignal, setResetSignal] = useState(0);
    const [proofError, setProofError] = useState<string | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const { data, setData, post, processing, errors } = useForm({
        agency_suffix: '',
        full_name: '',
        email: '',
        proof: null as File | null,
        phase: phase.code,
        turnstile_token: '',
    });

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

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/register', {
            forceFormData: true,
            preserveScroll: true,
            // A Turnstile token works once: always ask for a new one after an answer.
            onError: () => setResetSignal((n) => n + 1),
        });
    }

    const proofMessage = proofError ?? errors.proof;
    const canSubmit =
        !processing && data.proof !== null && data.turnstile_token !== '';
    // Only digits are copied: a transfer app does not want spaces or dashes.
    const accountDigits = (bank.account_number ?? '').replace(/\D/g, '');

    return (
        <form onSubmit={submit} className="flex flex-col gap-6" noValidate>
            <StepCard step={1} title="Data peserta">
                <div className="space-y-5">
                    {errors.phase && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.phase}
                        </p>
                    )}

                    <div className="space-y-2">
                        <AgencyCodeInput
                            value={data.agency_suffix}
                            invalid={!!errors.agency_suffix}
                            onChange={(value) =>
                                setData('agency_suffix', value)
                            }
                        />
                        <FieldError
                            id="agency_error"
                            message={errors.agency_suffix}
                        />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="full_name">Nama lengkap</Label>
                        <Input
                            id="full_name"
                            className="h-11"
                            autoComplete="name"
                            required
                            aria-describedby="name_error"
                            aria-invalid={!!errors.full_name}
                            value={data.full_name}
                            onChange={(e) =>
                                setData('full_name', e.target.value)
                            }
                        />
                        <FieldError
                            id="name_error"
                            message={errors.full_name}
                        />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="email">Email</Label>
                        <Input
                            id="email"
                            className="h-11"
                            type="email"
                            autoComplete="email"
                            required
                            aria-describedby="email_error"
                            aria-invalid={!!errors.email}
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                        />
                        <FieldError id="email_error" message={errors.email} />
                    </div>
                </div>
            </StepCard>

            <StepCard step={2} title="Transfer dan bukti pembayaran">
                <dl className="space-y-5">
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
                    <div className="border-t pt-5">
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
                <div className="mt-6 space-y-5 border-t pt-6">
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
                            <span className="font-medium">Bukti transfer</span>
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
                                Pilih bukti transfer dan selesaikan verifikasi
                                keamanan untuk mengirim.
                            </p>
                        )}
                    </div>
                </div>
            </StepCard>
        </form>
    );
}
