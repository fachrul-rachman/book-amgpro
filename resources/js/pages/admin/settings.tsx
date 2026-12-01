import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';

import { FlashNotice } from '@/components/flash-notice';
import { MoneyInput } from '@/components/money-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import type { Flash } from '@/types/page';

type PhaseRow = {
    code: string;
    label: string;
    paid: boolean;
    starts_at: string;
    ends_at: string;
    price_idr: number;
};

type Props = {
    settings: {
        event_name: string | null;
        bank_name: string | null;
        bank_account_number: string | null;
        bank_account_holder: string | null;
        banner_url: string | null;
    };
    phases: PhaseRow[];
    timezone_label: string;
    warnings: { free_without_list: boolean };
};

function FieldError({ message }: { message?: string }) {
    return message ? (
        <p role="alert" className="text-sm text-destructive">
            {message}
        </p>
    ) : null;
}

export default function Settings({
    settings,
    phases,
    timezone_label,
    warnings,
}: Props) {
    const { flash } = usePage<{ flash: Flash }>().props;
    const { data, setData, post, processing, errors } = useForm({
        event_name: settings.event_name ?? '',
        bank_name: settings.bank_name ?? '',
        bank_account_number: settings.bank_account_number ?? '',
        bank_account_holder: settings.bank_account_holder ?? '',
        banner: null as File | null,
        phases: Object.fromEntries(
            phases.map((p) => [
                p.code,
                {
                    starts_at: p.starts_at,
                    ends_at: p.ends_at,
                    price_idr: p.price_idr,
                },
            ]),
        ),
    });

    function setPhase(code: string, field: string, value: string | number) {
        setData('phases', {
            ...data.phases,
            [code]: { ...data.phases[code], [field]: value },
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/admin/settings', { forceFormData: true, preserveScroll: true });
    }

    const error = (key: string) =>
        (errors as Record<string, string | undefined>)[key];

    return (
        <>
            <Head title="Pengaturan" />
            <form
                onSubmit={submit}
                className="mx-auto max-w-3xl space-y-8"
                noValidate
            >
                <h1 className="text-xl font-semibold">Pengaturan</h1>

                <FlashNotice message={flash.status} />

                <section className="panel space-y-4 p-5 sm:p-6">
                    <h2 className="text-base font-semibold">Acara</h2>
                    <div className="space-y-2">
                        <Label htmlFor="event_name">Nama acara</Label>
                        <Input
                            id="event_name"
                            value={data.event_name}
                            aria-invalid={!!errors.event_name}
                            onChange={(e) =>
                                setData('event_name', e.target.value)
                            }
                        />
                        <FieldError message={errors.event_name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="banner">Banner</Label>
                        {settings.banner_url && (
                            <img
                                src={settings.banner_url}
                                alt="Banner saat ini"
                                className="h-auto max-h-56 w-auto rounded-md border"
                            />
                        )}
                        <Input
                            id="banner"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            aria-invalid={!!errors.banner}
                            onChange={(e) =>
                                setData('banner', e.target.files?.[0] ?? null)
                            }
                        />
                        <p className="text-sm text-muted-foreground">
                            JPG, PNG, atau WebP, maksimal 4 MB. Tanggal dan
                            lokasi acara cukup ditulis di gambar banner.
                            Kosongkan untuk mempertahankan banner saat ini.
                        </p>
                        <FieldError message={errors.banner} />
                    </div>
                </section>

                <section className="panel space-y-4 p-5 sm:p-6">
                    <h2 className="text-base font-semibold">
                        Rekening transfer
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="bank_name">Nama bank</Label>
                            <Input
                                id="bank_name"
                                value={data.bank_name}
                                aria-invalid={!!errors.bank_name}
                                onChange={(e) =>
                                    setData('bank_name', e.target.value)
                                }
                            />
                            <FieldError message={errors.bank_name} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="bank_account_number">
                                Nomor rekening
                            </Label>
                            <Input
                                id="bank_account_number"
                                inputMode="numeric"
                                value={data.bank_account_number}
                                aria-invalid={!!errors.bank_account_number}
                                onChange={(e) =>
                                    setData(
                                        'bank_account_number',
                                        e.target.value,
                                    )
                                }
                            />
                            <FieldError message={errors.bank_account_number} />
                        </div>
                        <div className="space-y-2 sm:col-span-2">
                            <Label htmlFor="bank_account_holder">
                                Nama pemilik rekening
                            </Label>
                            <Input
                                id="bank_account_holder"
                                value={data.bank_account_holder}
                                aria-invalid={!!errors.bank_account_holder}
                                onChange={(e) =>
                                    setData(
                                        'bank_account_holder',
                                        e.target.value,
                                    )
                                }
                            />
                            <FieldError message={errors.bank_account_holder} />
                        </div>
                    </div>
                </section>

                <section className="panel space-y-4 p-5 sm:p-6">
                    <div>
                        <h2 className="text-base font-semibold">
                            Jadwal fase tiket
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Waktu dalam {timezone_label}. Fase boleh bersambung
                            (selesai = mulai fase berikutnya) tetapi tidak boleh
                            tumpang tindih. Kosongkan jadwal untuk fase yang
                            belum dipakai.
                        </p>
                    </div>

                    {warnings.free_without_list && (
                        <p
                            role="status"
                            className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
                        >
                            Fase Gratis sudah dijadwalkan, tetapi daftar peserta
                            gratis masih kosong.
                        </p>
                    )}
                    <FieldError message={errors.phases} />

                    <div className="space-y-4">
                        {phases.map((phase) => (
                            <fieldset
                                key={phase.code}
                                className="grid gap-4 rounded-xl border bg-muted/40 p-4 sm:grid-cols-3"
                            >
                                <legend className="px-1 text-sm font-semibold">
                                    {phase.label}
                                </legend>
                                <div className="space-y-2">
                                    <Label htmlFor={`${phase.code}_start`}>
                                        Mulai
                                    </Label>
                                    <Input
                                        id={`${phase.code}_start`}
                                        type="datetime-local"
                                        value={
                                            data.phases[phase.code].starts_at
                                        }
                                        onChange={(e) =>
                                            setPhase(
                                                phase.code,
                                                'starts_at',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <FieldError
                                        message={error(
                                            `phases.${phase.code}.starts_at`,
                                        )}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor={`${phase.code}_end`}>
                                        Selesai
                                    </Label>
                                    <Input
                                        id={`${phase.code}_end`}
                                        type="datetime-local"
                                        value={data.phases[phase.code].ends_at}
                                        onChange={(e) =>
                                            setPhase(
                                                phase.code,
                                                'ends_at',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <FieldError
                                        message={error(
                                            `phases.${phase.code}.ends_at`,
                                        )}
                                    />
                                </div>
                                {phase.paid ? (
                                    <div className="space-y-2">
                                        <Label htmlFor={`${phase.code}_price`}>
                                            Harga (Rp)
                                        </Label>
                                        <MoneyInput
                                            id={`${phase.code}_price`}
                                            value={
                                                data.phases[phase.code]
                                                    .price_idr
                                            }
                                            invalid={
                                                !!error(
                                                    `phases.${phase.code}.price_idr`,
                                                )
                                            }
                                            onChange={(amount) =>
                                                setPhase(
                                                    phase.code,
                                                    'price_idr',
                                                    amount,
                                                )
                                            }
                                        />
                                        <FieldError
                                            message={error(
                                                `phases.${phase.code}.price_idr`,
                                            )}
                                        />
                                    </div>
                                ) : (
                                    <p className="self-end pb-2 text-sm text-muted-foreground">
                                        Harga: Rp0 (gratis)
                                    </p>
                                )}
                            </fieldset>
                        ))}
                    </div>
                </section>

                <Button
                    type="submit"
                    className="h-10 px-6 text-base font-semibold"
                    disabled={processing}
                >
                    {processing ? 'Menyimpan…' : 'Simpan pengaturan'}
                </Button>
            </form>
        </>
    );
}

Settings.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
