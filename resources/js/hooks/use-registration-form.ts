import { useForm } from '@inertiajs/react';

import type { AgencyPrefix } from '@/components/agency-code-input';

export function isMemorialDirectorName(value: string): boolean {
    const name = value.trim();

    return name !== '' && name !== '-';
}

export function isIndonesianMobile(value: string): boolean {
    const phone = value.trim();

    return (
        phone.length <= 40 &&
        /^(?:\+62|[0-9])[0-9 ().-]*$/.test(phone) &&
        /^(?:\+?62|0)?8[0-9]{8,11}$/.test(phone.replace(/[ ().-]/g, ''))
    );
}

/** One form for the whole public registration: step 1 fills it, step 2 (free or paid) submits it. */
export function useRegistrationForm(phase: string) {
    return useForm({
        agency_prefix: 'AZHR' as AgencyPrefix,
        agency_suffix: '',
        full_name: '',
        memorial_director_name: '',
        email: '',
        whatsapp_phone: '',
        whatsapp_consent: false,
        sender_account_name: '',
        proof: null as File | null,
        phase,
        turnstile_token: '',
    });
}

export type RegistrationForm = ReturnType<typeof useRegistrationForm>;
