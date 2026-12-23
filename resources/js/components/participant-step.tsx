import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';

import { AgencyCodeInput } from '@/components/agency-code-input';
import type { AgencyPrefix } from '@/components/agency-code-input';
import { StepCard } from '@/components/step-card';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    isIndonesianMobile,
    isMemorialDirectorName,
} from '@/hooks/use-registration-form';
import type { RegistrationForm } from '@/hooks/use-registration-form';
import { isEmail } from '@/lib/email';
import { postJson } from '@/lib/http';

export type Lookup =
    | { status: 'idle' }
    | { status: 'loading' }
    | { status: 'eligible'; name: string }
    | { status: 'paid' | 'taken' | 'closed' }
    | { status: 'error'; message: string };

type LookupAnswer = { status: string; name: string | null };

const MESSAGES: Record<string, string> = {
    taken: 'Kode agency ini sudah terdaftar. Hubungi panitia jika ada kendala.',
    closed: 'Pendaftaran sedang ditutup.',
};

const PHONE_ERROR =
    'Masukkan nomor WhatsApp dengan format nomor Indonesia, misalnya 081234567890.';
const DIRECTOR_NAME_ERROR = 'Masukkan nama Memorial Director.';

function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-sm text-destructive">
            {message}
        </p>
    ) : null;
}

/**
 * Step 1 of every registration: who you are. "Lanjut" checks the agency code on the server (its own security
 * check) and the answer decides step 2: the free ticket for a listed agency, the transfer for anyone else while
 * a paid phase is open, a closed notice otherwise. Nothing about the free ticket shows before that answer.
 */
export function ParticipantStep({
    form,
    lookup,
    onLookup,
    siteKey,
    whatsappEnabled,
}: {
    form: RegistrationForm;
    lookup: Lookup;
    onLookup: (lookup: Lookup) => void;
    siteKey: string | null;
    whatsappEnabled: boolean;
}) {
    const { data, setData, errors } = form;
    const [token, setToken] = useState('');
    const [resetSignal, setResetSignal] = useState(0);
    const [emailTouched, setEmailTouched] = useState(false);
    const agencyError = useRef<HTMLDivElement>(null);
    const checking = lookup.status === 'loading';
    const emailValid = isEmail(data.email);
    const directorNameValid = isMemorialDirectorName(
        data.memorial_director_name,
    );
    const emailMessage =
        errors.email ??
        (emailTouched && data.email !== '' && !emailValid
            ? 'Format email belum benar. Contoh: nama@email.com'
            : undefined);

    useEffect(() => {
        if (
            lookup.status === 'error' ||
            lookup.status === 'taken' ||
            lookup.status === 'closed'
        ) {
            agencyError.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [lookup.status]);

    function changeCode(value: string) {
        // A different code makes the earlier answer stale: never keep another agency's name or step 2.
        setData('agency_suffix', value);
        form.clearErrors('agency_prefix', 'agency_suffix');
        onLookup({ status: 'idle' });
    }

    function changePrefix(prefix: AgencyPrefix) {
        setData('agency_prefix', prefix);
        form.clearErrors('agency_prefix', 'agency_suffix');
        onLookup({ status: 'idle' });
    }

    async function search(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (checking) {
            return;
        }

        if (!directorNameValid) {
            form.setError('memorial_director_name', DIRECTOR_NAME_ERROR);
            event.currentTarget
                .querySelector<HTMLInputElement>('#memorial_director_name')
                ?.focus();

            return;
        }

        const phoneValid = isIndonesianMobile(data.whatsapp_phone);
        if (!phoneValid || (whatsappEnabled && !data.whatsapp_consent)) {
            const field = phoneValid ? 'whatsapp_consent' : 'whatsapp_phone';
            form.setError(
                field,
                field === 'whatsapp_phone'
                    ? PHONE_ERROR
                    : 'Centang persetujuan untuk menerima tiket lewat WhatsApp.',
            );
            event.currentTarget
                .querySelector<HTMLInputElement>(`[name="${field}"]`)
                ?.focus();

            return;
        }
        onLookup({ status: 'loading' });

        try {
            const { status, data: answer } = await postJson<LookupAnswer>(
                '/lookup',
                {
                    agency_prefix: data.agency_prefix,
                    agency_suffix: data.agency_suffix,
                    turnstile_token: token,
                },
            );

            if (status === 200 && answer) {
                onLookup(
                    answer.status === 'eligible' && answer.name
                        ? { status: 'eligible', name: answer.name }
                        : {
                              status: answer.status as
                                  | 'paid'
                                  | 'taken'
                                  | 'closed',
                          },
                );
            } else if (status === 429) {
                onLookup({
                    status: 'error',
                    message:
                        'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.',
                });
            } else {
                onLookup({
                    status: 'error',
                    message:
                        'Verifikasi keamanan gagal atau kode tidak valid. Silakan coba lagi.',
                });
            }
        } catch {
            onLookup({
                status: 'error',
                message:
                    'Koneksi bermasalah. Periksa internet Anda, lalu coba lagi.',
            });
        } finally {
            // A Turnstile token works once.
            setResetSignal((n) => n + 1);
        }
    }

    const agencyMessage =
        errors.agency_prefix ??
        errors.agency_suffix ??
        (lookup.status === 'error'
            ? lookup.message
            : (MESSAGES[lookup.status] ?? undefined));
    const answered = lookup.status === 'eligible' || lookup.status === 'paid';

    return (
        <StepCard step={1} title="Data peserta">
            <form onSubmit={search} className="space-y-5" noValidate>
                <div className="space-y-2">
                    <AgencyCodeInput
                        prefix={data.agency_prefix}
                        onPrefixChange={changePrefix}
                        value={data.agency_suffix}
                        invalid={!!agencyMessage}
                        disabled={checking}
                        onChange={changeCode}
                    />
                    <div ref={agencyError} id="agency_error" aria-live="polite">
                        <FieldError
                            id="agency_message"
                            message={agencyMessage}
                        />
                    </div>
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
                        onChange={(e) => setData('full_name', e.target.value)}
                    />
                    <FieldError id="name_error" message={errors.full_name} />
                </div>

                <div className="space-y-2">
                    <Label htmlFor="memorial_director_name">
                        Nama Memorial Director
                    </Label>
                    <Input
                        id="memorial_director_name"
                        name="memorial_director_name"
                        className="h-11"
                        maxLength={255}
                        required
                        aria-describedby="director_name_error"
                        aria-invalid={!!errors.memorial_director_name}
                        value={data.memorial_director_name}
                        onChange={(event) => {
                            setData(
                                'memorial_director_name',
                                event.target.value,
                            );
                            form.clearErrors('memorial_director_name');
                        }}
                        onBlur={() => {
                            if (!directorNameValid) {
                                form.setError(
                                    'memorial_director_name',
                                    DIRECTOR_NAME_ERROR,
                                );
                            }
                        }}
                    />
                    <FieldError
                        id="director_name_error"
                        message={errors.memorial_director_name}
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
                        aria-invalid={!!emailMessage}
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        onBlur={() => setEmailTouched(true)}
                    />
                    <FieldError id="email_error" message={emailMessage} />
                </div>

                <div className="space-y-3">
                    <div className="space-y-2">
                        <Label htmlFor="whatsapp_phone">Nomor WhatsApp</Label>
                        <Input
                            id="whatsapp_phone"
                            name="whatsapp_phone"
                            className="h-11"
                            type="tel"
                            autoComplete="tel"
                            maxLength={40}
                            required
                            value={data.whatsapp_phone}
                            onChange={(event) => {
                                setData('whatsapp_phone', event.target.value);
                                form.clearErrors('whatsapp_phone');
                            }}
                            onBlur={() => {
                                if (
                                    data.whatsapp_phone.trim() &&
                                    !isIndonesianMobile(data.whatsapp_phone)
                                ) {
                                    form.setError(
                                        'whatsapp_phone',
                                        PHONE_ERROR,
                                    );
                                }
                            }}
                            aria-invalid={!!errors.whatsapp_phone}
                            aria-describedby="whatsapp_phone_error"
                        />
                        <FieldError
                            id="whatsapp_phone_error"
                            message={errors.whatsapp_phone}
                        />
                    </div>
                    {whatsappEnabled && (
                        <>
                            <label className="flex min-h-12 items-start gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    name="whatsapp_consent"
                                    className="mt-0.5 size-5 shrink-0 accent-primary"
                                    required
                                    checked={data.whatsapp_consent}
                                    onChange={(event) => {
                                        setData(
                                            'whatsapp_consent',
                                            event.target.checked,
                                        );
                                        form.clearErrors('whatsapp_consent');
                                    }}
                                    aria-describedby="whatsapp_consent_error"
                                    aria-invalid={!!errors.whatsapp_consent}
                                />
                                <span>
                                    Saya setuju menerima tiket acara dari
                                    panitia AMGPRO lewat WhatsApp. Hubungi
                                    panitia untuk berhenti menerima pesan.
                                </span>
                            </label>
                            <FieldError
                                id="whatsapp_consent_error"
                                message={errors.whatsapp_consent}
                            />
                        </>
                    )}
                </div>

                {siteKey ? (
                    <Turnstile
                        siteKey={siteKey}
                        action="lookup"
                        resetSignal={resetSignal}
                        onToken={setToken}
                    />
                ) : (
                    <p role="alert" className="text-sm text-destructive">
                        Verifikasi keamanan belum dikonfigurasi. Hubungi
                        panitia.
                    </p>
                )}

                <Button
                    type="submit"
                    className="h-11 w-full text-base font-semibold"
                    variant={answered ? 'outline' : 'default'}
                    disabled={
                        checking ||
                        data.agency_suffix === '' ||
                        data.full_name.trim() === '' ||
                        !directorNameValid ||
                        !emailValid ||
                        token === ''
                    }
                >
                    {checking ? 'Memeriksa kode agency…' : 'Lanjut'}
                </Button>
            </form>
        </StepCard>
    );
}
