import { Head } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';

import { FreeRegistrationForm } from '@/components/free-registration-form';
import { PaidRegistrationForm } from '@/components/paid-registration-form';
import type { Bank } from '@/components/paid-registration-form';
import { ParticipantStep } from '@/components/participant-step';
import type { Lookup } from '@/components/participant-step';
import { Pill } from '@/components/step-card';
import {
    isIndonesianMobile,
    useRegistrationForm,
} from '@/hooks/use-registration-form';
import PublicLayout from '@/layouts/public-layout';
import type { Phase } from '@/types/page';

type Props = {
    event: { name: string | null; banner_url: string | null };
    phase: Phase | null;
    bank: Bank | null;
    turnstile_site_key: string | null;
    whatsapp_enabled: boolean;
};

export default function Show({
    event,
    phase,
    bank,
    turnstile_site_key,
    whatsapp_enabled,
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

            <Entry
                phase={phase}
                bank={bank}
                siteKey={turnstile_site_key}
                whatsappEnabled={whatsapp_enabled}
            />
        </>
    );
}

Show.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;

/**
 * Two steps. Step 1 collects code, name and email; the server's answer to the code picks step 2:
 * the free ticket for a listed agency, the transfer for anyone else while a paid phase is open,
 * a closed notice otherwise.
 */
function Entry({
    phase,
    bank,
    siteKey,
    whatsappEnabled,
}: {
    phase: Phase | null;
    bank: Bank | null;
    siteKey: string | null;
    whatsappEnabled: boolean;
}) {
    const form = useRegistrationForm(phase?.code ?? '');
    const [lookup, setLookup] = useState<Lookup>({ status: 'idle' });
    const contactReady =
        isIndonesianMobile(form.data.whatsapp_phone) &&
        (!whatsappEnabled || form.data.whatsapp_consent);

    return (
        <div className="flex flex-col gap-6">
            <ParticipantStep
                form={form}
                lookup={lookup}
                onLookup={setLookup}
                siteKey={siteKey}
                whatsappEnabled={whatsappEnabled}
            />

            {lookup.status === 'eligible' && (
                <FreeRegistrationForm
                    form={form}
                    name={lookup.name}
                    siteKey={siteKey}
                    whatsappEnabled={whatsappEnabled}
                    contactReady={contactReady}
                />
            )}

            {lookup.status === 'paid' && phase && bank && (
                <PaidRegistrationForm
                    form={form}
                    phase={phase}
                    bank={bank}
                    siteKey={siteKey}
                    contactReady={contactReady}
                />
            )}
            {lookup.status === 'paid' && !(phase && bank) && (
                <p role="alert" className="text-center text-destructive">
                    Fase pendaftaran telah berubah. Muat ulang halaman.
                </p>
            )}
        </div>
    );
}
