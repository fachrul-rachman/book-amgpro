import { useForm } from '@inertiajs/react';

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
        agency_suffix: '',
        full_name: '',
        email: '',
        whatsapp_phone: '',
        whatsapp_consent: false,
        proof: null as File | null,
        phase,
        turnstile_token: '',
    });
}

export type RegistrationForm = ReturnType<typeof useRegistrationForm>;
