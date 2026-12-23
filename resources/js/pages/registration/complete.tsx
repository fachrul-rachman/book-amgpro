import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import { AgencyCodeInput } from '@/components/agency-code-input';
import type { AgencyPrefix } from '@/components/agency-code-input';
import { StepCard } from '@/components/step-card';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '@/layouts/public-layout';
import { postJson } from '@/lib/http';

const TITLE = 'Lengkapi Data Pemesanan';
const FIELD_LABELS = {
    memorial_director_name: 'Nama Memorial Director',
    sender_account_name: 'Nama pemilik rekening pengirim',
};

type Field = keyof typeof FIELD_LABELS;
type Result =
    | { status: 'missing'; fields: Field[] }
    | { status: 'unavailable' | 'complete' | 'saved' };
type Errors = Partial<Record<string, string[]>>;
type Response = Result | { errors: Errors };

const TITLES = {
    check: 'Cek kode agency',
    missing: 'Lengkapi data',
    unavailable: 'Pemesanan belum tersedia untuk dilengkapi',
    complete: 'Data pemesanan sudah lengkap',
    saved: 'Data berhasil disimpan',
};

export default function Complete({
    turnstile_site_key,
}: {
    turnstile_site_key: string | null;
}) {
    const [prefix, setPrefix] = useState<AgencyPrefix>('AZHR');
    const [agency, setAgency] = useState('');
    const [values, setValues] = useState<Partial<Record<Field, string>>>({});
    const [result, setResult] = useState<Result | null>(null);
    const [token, setToken] = useState('');
    const [resetSignal, setResetSignal] = useState(0);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [notice, setNotice] = useState('');
    const stage = result?.status ?? 'check';
    const fields = result?.status === 'missing' ? result.fields : null;
    const endpoint = fields ? '/lengkapi-data' : '/lengkapi-data/cek';

    function reset() {
        setResult(null);
        setPrefix('AZHR');
        setAgency('');
        setValues({});
        setToken('');
        setErrors({});
        setNotice('');
        requestAnimationFrame(() =>
            document.getElementById('agency_suffix')?.focus(),
        );
    }

    async function submit(event: FormEvent) {
        event.preventDefault();
        if (busy || !token || !agency) {
            return;
        }

        setBusy(true);
        setErrors({});
        setNotice('');

        try {
            const { status, data } = await postJson<Response>(endpoint, {
                agency_prefix: prefix,
                agency_suffix: agency,
                turnstile_token: token,
                ...Object.fromEntries(
                    (fields ?? []).map((field) => [field, values[field] ?? '']),
                ),
            });

            if (status === 200 && data && 'status' in data) {
                setResult(data);
            } else if (status === 422 && data && 'errors' in data) {
                setErrors(data.errors);
                const firstField = Object.keys(data.errors)[0];
                if (firstField) {
                    requestAnimationFrame(() =>
                        document.getElementById(firstField)?.focus(),
                    );
                }
            } else if (status === 429) {
                setNotice(
                    'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.',
                );
            } else {
                setNotice(
                    'Permintaan belum dapat dipastikan. Silakan coba lagi.',
                );
            }
        } catch {
            setNotice(
                'Koneksi bermasalah. Periksa internet Anda, lalu coba lagi.',
            );
        } finally {
            setBusy(false);
            setToken('');
            setResetSignal((count) => count + 1);
        }
    }

    return (
        <>
            <Head title={TITLE} />
            <h1 className="text-center text-2xl font-extrabold text-gold-light sm:text-3xl">
                {TITLE}
            </h1>

            <StepCard
                key={stage}
                step={result ? 2 : 1}
                title={TITLES[stage]}
                focusOnMount={result !== null}
            >
                {!result || fields ? (
                    <form
                        action={endpoint}
                        method="post"
                        onSubmit={submit}
                        className="space-y-5"
                    >
                        {fields ? (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    Kode agency {prefix}
                                    {agency}
                                </p>
                                {fields.map((field) => (
                                    <div key={field} className="space-y-2">
                                        <Label htmlFor={field}>
                                            {FIELD_LABELS[field]}
                                        </Label>
                                        <Input
                                            id={field}
                                            name={field}
                                            required
                                            maxLength={255}
                                            disabled={busy}
                                            value={values[field] ?? ''}
                                            onChange={(event) => {
                                                setValues({
                                                    ...values,
                                                    [field]: event.target.value,
                                                });
                                                setErrors({
                                                    ...errors,
                                                    [field]: undefined,
                                                });
                                            }}
                                            aria-invalid={!!errors[field]}
                                            aria-describedby={
                                                [
                                                    field ===
                                                    'sender_account_name'
                                                        ? 'sender_hint'
                                                        : '',
                                                    errors[field]
                                                        ? `${field}_error`
                                                        : '',
                                                ]
                                                    .filter(Boolean)
                                                    .join(' ') || undefined
                                            }
                                        />
                                        {field === 'sender_account_name' && (
                                            <p
                                                id="sender_hint"
                                                className="text-sm text-muted-foreground"
                                            >
                                                Isi sesuai nama yang tercantum
                                                pada bukti transfer.
                                            </p>
                                        )}
                                        <FieldError
                                            id={`${field}_error`}
                                            message={errors[field]?.[0]}
                                        />
                                    </div>
                                ))}
                            </>
                        ) : (
                            <div className="space-y-2">
                                <AgencyCodeInput
                                    prefix={prefix}
                                    onPrefixChange={(value) => {
                                        setPrefix(value);
                                        setErrors({});
                                    }}
                                    value={agency}
                                    onChange={(value) => {
                                        setAgency(value);
                                        setErrors({});
                                    }}
                                    disabled={busy}
                                    invalid={
                                        !!(
                                            errors.agency_prefix ??
                                            errors.agency_suffix
                                        )
                                    }
                                />
                                <div id="agency_error">
                                    <FieldError
                                        message={
                                            errors.agency_prefix?.[0] ??
                                            errors.agency_suffix?.[0]
                                        }
                                    />
                                </div>
                            </div>
                        )}
                        {turnstile_site_key ? (
                            <Turnstile
                                siteKey={turnstile_site_key}
                                action={
                                    fields ? 'complete_save' : 'complete_lookup'
                                }
                                onToken={setToken}
                                resetSignal={resetSignal}
                            />
                        ) : (
                            <FieldError message="Verifikasi keamanan belum dikonfigurasi. Hubungi panitia." />
                        )}
                        <FieldError
                            message={errors.turnstile_token?.[0] ?? notice}
                        />
                        <Button
                            type="submit"
                            disabled={busy || !token}
                            className="h-11 w-full"
                        >
                            {fields
                                ? busy
                                    ? 'Menyimpan…'
                                    : 'Simpan data'
                                : busy
                                  ? 'Mengecek…'
                                  : 'Cek kode agency'}
                        </Button>
                    </form>
                ) : result.status !== 'saved' ? (
                    <p className="text-sm text-muted-foreground">
                        {result.status === 'complete'
                            ? 'Jika ingin membuat pemesanan baru, buka halaman pendaftaran.'
                            : 'Periksa kembali kode agency. Untuk membuat pemesanan baru, buka halaman pendaftaran.'}
                    </p>
                ) : null}

                {result && (
                    <div className="mt-4 flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={reset}
                        >
                            Cek kode lain
                        </Button>
                        {(result.status === 'complete' ||
                            result.status === 'unavailable') && (
                            <Button asChild>
                                <Link href="/">Ke halaman pendaftaran</Link>
                            </Button>
                        )}
                    </div>
                )}
            </StepCard>
        </>
    );
}

function FieldError({ id, message }: { id?: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-sm text-destructive">
            {message}
        </p>
    ) : null;
}

Complete.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
