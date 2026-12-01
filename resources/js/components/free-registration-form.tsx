import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { AgencyCodeInput } from '@/components/agency-code-input';
import { StepCard } from '@/components/step-card';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { postJson } from '@/lib/http';
import type { Phase } from '@/types/page';

type Lookup =
    | { status: 'idle' }
    | { status: 'loading' }
    | { status: 'eligible'; name: string }
    | { status: 'not_found' | 'taken' | 'closed' }
    | { status: 'error'; message: string };

type LookupAnswer = { status: string; name: string | null };

const MESSAGES: Record<string, string> = {
    not_found: 'Kode agency tidak ditemukan di daftar peserta gratis.',
    taken: 'Kode agency ini sudah terdaftar. Hubungi panitia jika ada kendala.',
    closed: 'Pendaftaran gratis sedang ditutup. Muat ulang halaman.',
};

/** Two steps: look the code up (its own security check), then confirm with an email (a second check). */
export function FreeRegistrationForm({
    phase,
    siteKey,
}: {
    phase: Phase;
    siteKey: string | null;
}) {
    const [lookup, setLookup] = useState<Lookup>({ status: 'idle' });
    const [lookupToken, setLookupToken] = useState('');
    const [lookupReset, setLookupReset] = useState(0);
    const [registerReset, setRegisterReset] = useState(0);
    const { data, setData, post, processing, errors } = useForm({
        agency_suffix: '',
        email: '',
        phase: phase.code,
        turnstile_token: '',
    });

    function changeCode(value: string) {
        // A different code makes the earlier answer stale: never show another agency's name.
        setData('agency_suffix', value);
        setLookup({ status: 'idle' });
    }

    async function search(event: FormEvent) {
        event.preventDefault();
        setLookup({ status: 'loading' });

        try {
            const { status, data: answer } = await postJson<LookupAnswer>(
                '/lookup',
                {
                    agency_suffix: data.agency_suffix,
                    turnstile_token: lookupToken,
                },
            );

            if (status === 200 && answer) {
                setLookup(
                    answer.status === 'eligible' && answer.name
                        ? { status: 'eligible', name: answer.name }
                        : {
                              status: answer.status as
                                  | 'not_found'
                                  | 'taken'
                                  | 'closed',
                          },
                );
            } else if (status === 429) {
                setLookup({
                    status: 'error',
                    message:
                        'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.',
                });
            } else {
                setLookup({
                    status: 'error',
                    message:
                        'Verifikasi keamanan gagal atau kode tidak valid. Silakan coba lagi.',
                });
            }
        } catch {
            setLookup({
                status: 'error',
                message:
                    'Koneksi bermasalah. Periksa internet Anda, lalu coba lagi.',
            });
        } finally {
            // A Turnstile token works once.
            setLookupReset((n) => n + 1);
        }
    }

    function register(event: FormEvent) {
        event.preventDefault();
        post('/register/free', {
            preserveScroll: true,
            onError: () => setRegisterReset((n) => n + 1),
        });
    }

    const eligible = lookup.status === 'eligible';
    const message =
        lookup.status === 'error'
            ? lookup.message
            : lookup.status in MESSAGES
              ? MESSAGES[lookup.status]
              : null;

    return (
        <div className="flex flex-col gap-6">
            {errors.phase && (
                <p role="alert" className="text-sm text-destructive">
                    {errors.phase}
                </p>
            )}

            <StepCard step={1} title="Cari kode agency">
                <form onSubmit={search} className="space-y-4" noValidate>
                    <p className="text-sm text-muted-foreground">
                        Khusus agency yang sudah terdaftar di daftar peserta.
                    </p>

                    <div className="space-y-2">
                        <AgencyCodeInput
                            value={data.agency_suffix}
                            invalid={!!errors.agency_suffix}
                            onChange={changeCode}
                        />
                    </div>

                    {siteKey ? (
                        <Turnstile
                            siteKey={siteKey}
                            action="lookup"
                            resetSignal={lookupReset}
                            onToken={setLookupToken}
                        />
                    ) : (
                        <p role="alert" className="text-sm text-destructive">
                            Verifikasi keamanan belum dikonfigurasi. Hubungi
                            panitia.
                        </p>
                    )}

                    <div id="agency_error" aria-live="polite">
                        {(message || errors.agency_suffix) && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.agency_suffix ?? message}
                            </p>
                        )}
                    </div>

                    <Button
                        type="submit"
                        className="h-11 w-full text-base font-semibold"
                        variant={eligible ? 'outline' : 'default'}
                        disabled={
                            lookup.status === 'loading' ||
                            data.agency_suffix === '' ||
                            lookupToken === ''
                        }
                    >
                        {lookup.status === 'loading' ? 'Mencari…' : 'Cari kode'}
                    </Button>
                </form>
            </StepCard>

            {eligible && (
                <div className="rise">
                    <StepCard step={2} title="Konfirmasi dan email">
                        <form
                            onSubmit={register}
                            className="space-y-5"
                            noValidate
                        >
                            <div className="space-y-2">
                                <Label htmlFor="member_name">Nama</Label>
                                <Input
                                    id="member_name"
                                    className="h-11"
                                    readOnly
                                    value={lookup.name}
                                    aria-describedby="member_name_hint"
                                />
                                <p
                                    id="member_name_hint"
                                    className="text-sm text-muted-foreground"
                                >
                                    Nama diambil dari daftar peserta dan tidak
                                    bisa diubah. Salah nama? Hubungi panitia.
                                </p>
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="email">Email</Label>
                                <Input
                                    id="email"
                                    className="h-11"
                                    type="email"
                                    autoComplete="email"
                                    required
                                    aria-invalid={!!errors.email}
                                    value={data.email}
                                    onChange={(e) =>
                                        setData('email', e.target.value)
                                    }
                                />
                                {errors.email && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {errors.email}
                                    </p>
                                )}
                            </div>

                            {siteKey && (
                                <Turnstile
                                    siteKey={siteKey}
                                    action="register"
                                    resetSignal={registerReset}
                                    onToken={(token) =>
                                        setData('turnstile_token', token)
                                    }
                                />
                            )}
                            {errors.turnstile_token && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {errors.turnstile_token}
                                </p>
                            )}

                            <Button
                                type="submit"
                                className="h-12 w-full text-base font-bold shadow-[0_0_30px_-8px_rgb(245_185_28/0.7)]"
                                disabled={
                                    processing ||
                                    data.email === '' ||
                                    data.turnstile_token === ''
                                }
                            >
                                {processing
                                    ? 'Mengirim…'
                                    : 'Daftar dan kirim tiket'}
                            </Button>
                        </form>
                    </StepCard>
                </div>
            )}
        </div>
    );
}
