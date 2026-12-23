import { Gift } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { StepCard } from '@/components/step-card';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { isMemorialDirectorName } from '@/hooks/use-registration-form';
import type { RegistrationForm } from '@/hooks/use-registration-form';
import { isEmail } from '@/lib/email';

/** Step 2 for an agency on the list: the transfer part is replaced by the free ticket. */
export function FreeRegistrationForm({
    form,
    name,
    siteKey,
    whatsappEnabled,
    contactReady,
}: {
    form: RegistrationForm;
    name: string;
    siteKey: string | null;
    whatsappEnabled: boolean;
    contactReady: boolean;
}) {
    const [resetSignal, setResetSignal] = useState(0);
    const { data, setData, post, processing, errors, transform } = form;

    // The same conditions as the button: Enter in a field must not get around them.
    const canSubmit =
        !processing &&
        contactReady &&
        isMemorialDirectorName(data.memorial_director_name) &&
        isEmail(data.email) &&
        data.turnstile_token !== '';

    function register(event: FormEvent) {
        event.preventDefault();

        if (!canSubmit) {
            return;
        }

        // The participant name comes from the eligibility list.
        transform((d) => ({
            agency_prefix: d.agency_prefix,
            agency_suffix: d.agency_suffix,
            memorial_director_name: d.memorial_director_name,
            email: d.email,
            whatsapp_phone: d.whatsapp_phone,
            whatsapp_consent: d.whatsapp_consent,
            turnstile_token: d.turnstile_token,
        }));
        post('/register/free', {
            preserveScroll: true,
            onError: () => setResetSignal((n) => n + 1),
        });
    }

    return (
        <StepCard step={2} title="Tiket gratis" focusOnMount>
            <form onSubmit={register} className="space-y-4" noValidate>
                <div className="rise rounded-2xl border border-primary/50 bg-linear-to-b from-[#2b2114] to-[#100e0d] px-5 py-6 text-center shadow-[inset_0_1px_0_rgb(255_216_118/0.18),0_10px_32px_-22px_rgb(245_185_28/0.76)] sm:px-8 sm:py-8">
                    <div className="mx-auto mb-3 grid size-12 place-items-center rounded-full border border-primary/45 bg-primary/10 text-gold-light">
                        <Gift aria-hidden="true" className="size-6" />
                    </div>
                    <h3 className="text-2xl leading-tight font-extrabold text-balance wrap-anywhere text-gold-light sm:text-3xl">
                        Selamat, {name}!
                    </h3>
                    <p className="mx-auto mt-3 max-w-sm text-sm leading-relaxed sm:text-base">
                        Sebagai apresiasi atas prestasi Anda, Anda terpilih
                        menerima tiket gratis{' '}
                        <strong>AMGPRO Annual Celebration 2027</strong>.
                    </p>
                </div>

                {siteKey && (
                    <Turnstile
                        siteKey={siteKey}
                        action="register"
                        resetSignal={resetSignal}
                        onToken={(token) => setData('turnstile_token', token)}
                    />
                )}
                {errors.turnstile_token && (
                    <p role="alert" className="text-sm text-destructive">
                        {errors.turnstile_token}
                    </p>
                )}

                <div className="space-y-2 text-center text-sm text-muted-foreground">
                    <Button
                        type="submit"
                        className="h-12 w-full text-base font-bold shadow-[0_0_30px_-8px_rgb(245_185_28/0.7)]"
                        disabled={!canSubmit}
                        aria-describedby="free_ticket_delivery"
                    >
                        {processing
                            ? 'Mengonfirmasi…'
                            : 'Konfirmasi tiket gratis'}
                    </Button>
                    {!canSubmit && !processing && (
                        <p>
                            {!contactReady
                                ? 'Periksa data kontak di langkah 1.'
                                : isEmail(data.email)
                                  ? 'Tunggu verifikasi keamanan selesai untuk mengonfirmasi.'
                                  : 'Perbaiki email di langkah 1 untuk mengonfirmasi.'}
                        </p>
                    )}
                    <p id="free_ticket_delivery" className="wrap-anywhere">
                        Setelah konfirmasi, QR tiket dikirim ke {data.email}
                        {whatsappEnabled
                            ? ` dan WhatsApp ${data.whatsapp_phone}`
                            : ''}
                        .
                    </p>
                    <p>Salah nama? Hubungi panitia.</p>
                </div>
            </form>
        </StepCard>
    );
}
