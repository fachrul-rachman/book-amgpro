import { Gift } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { StepCard } from '@/components/step-card';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
        isEmail(data.email) &&
        data.turnstile_token !== '';

    function register(event: FormEvent) {
        event.preventDefault();

        if (!canSubmit) {
            return;
        }

        // The name always comes from the eligibility list.
        transform((d) => ({
            agency_suffix: d.agency_suffix,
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
        <div className="rise">
            <StepCard step={2} title="Tiket gratis">
                <form onSubmit={register} className="space-y-5" noValidate>
                    <div
                        role="status"
                        className="flex items-start gap-3 rounded-xl border border-primary/40 bg-muted/40 p-4"
                    >
                        <Gift
                            className="mt-0.5 size-6 shrink-0 text-gold-light"
                            aria-hidden="true"
                        />
                        <p className="font-semibold text-gold-light">
                            Selamat Anda mendapatkan Free Ticket AMGPRO Annual
                            Celebration 2027 atas Prestasi Anda
                        </p>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="member_name">Nama di tiket</Label>
                        <Input
                            id="member_name"
                            className="h-11"
                            readOnly
                            value={name}
                            aria-describedby="member_name_hint"
                        />
                        <p
                            id="member_name_hint"
                            className="text-sm text-muted-foreground"
                        >
                            Nama diambil dari daftar peserta dan tidak bisa
                            diubah. Salah nama? Hubungi panitia. Tiket dikirim
                            ke {data.email}
                            {whatsappEnabled
                                ? ` dan WhatsApp ${data.whatsapp_phone}`
                                : ''}
                            .
                        </p>
                    </div>

                    {siteKey && (
                        <Turnstile
                            siteKey={siteKey}
                            action="register"
                            resetSignal={resetSignal}
                            onToken={(token) =>
                                setData('turnstile_token', token)
                            }
                        />
                    )}
                    {errors.turnstile_token && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.turnstile_token}
                        </p>
                    )}

                    <div className="space-y-2">
                        <Button
                            type="submit"
                            className="h-12 w-full text-base font-bold shadow-[0_0_30px_-8px_rgb(245_185_28/0.7)]"
                            disabled={!canSubmit}
                        >
                            {processing
                                ? 'Mengirim…'
                                : 'Daftar dan kirim tiket'}
                        </Button>
                        {!canSubmit && !processing && (
                            <p className="text-center text-sm text-muted-foreground">
                                {!contactReady
                                    ? 'Periksa data kontak di langkah 1.'
                                    : isEmail(data.email)
                                      ? 'Tunggu verifikasi keamanan selesai untuk mengirim.'
                                      : 'Perbaiki email di langkah 1 untuk mengirim.'}
                            </p>
                        )}
                    </div>
                </form>
            </StepCard>
        </div>
    );
}
