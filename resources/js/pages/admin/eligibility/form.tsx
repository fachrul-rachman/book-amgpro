import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';

import { AgencyCodeInput } from '@/components/agency-code-input';
import type { AgencyPrefix } from '@/components/agency-code-input';
import { ConfirmPanel } from '@/components/confirm-panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';

type Props = {
    agency: {
        code: string;
        full_name: string;
        level: string;
        memorial_director_name: string;
    } | null;
};

export default function Form({ agency }: Props) {
    const { data, setData, post, put, processing, errors } = useForm({
        agency_prefix: 'AZHR' as AgencyPrefix,
        agency_suffix: '',
        full_name: agency?.full_name ?? '',
        level: agency?.level ?? '',
        memorial_director_name:
            agency?.memorial_director_name === '-'
                ? ''
                : (agency?.memorial_director_name ?? ''),
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (agency) {
            put(`/admin/eligibility/${agency.code}`);
        } else {
            post('/admin/eligibility');
        }
    }

    return (
        <>
            <Head title={agency ? `Ubah ${agency.code}` : 'Tambah peserta'} />
            <div className="max-w-md space-y-8">
                <form
                    onSubmit={submit}
                    className="panel space-y-5 p-5 sm:p-6"
                    noValidate
                >
                    <div>
                        <Link
                            href="/admin/eligibility"
                            className="text-sm underline underline-offset-4"
                        >
                            ← Kembali ke daftar
                        </Link>
                        <h1 className="mt-2 text-xl font-semibold">
                            {agency
                                ? `Ubah peserta ${agency.code}`
                                : 'Tambah peserta gratis'}
                        </h1>
                    </div>

                    {agency ? (
                        <div className="space-y-1">
                            <p className="text-sm text-muted-foreground">
                                Kode agency
                            </p>
                            <p className="font-mono">{agency.code}</p>
                            <p className="text-sm text-muted-foreground">
                                Kode tidak bisa diubah. Untuk mengganti kode,
                                hapus peserta ini lalu tambahkan yang baru.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-2">
                            <AgencyCodeInput
                                prefix={data.agency_prefix}
                                onPrefixChange={(prefix) =>
                                    setData('agency_prefix', prefix)
                                }
                                value={data.agency_suffix}
                                invalid={
                                    !!(
                                        errors.agency_prefix ??
                                        errors.agency_suffix
                                    )
                                }
                                onChange={(value) =>
                                    setData('agency_suffix', value)
                                }
                            />
                            {(errors.agency_prefix || errors.agency_suffix) && (
                                <p
                                    id="agency_error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {errors.agency_prefix ??
                                        errors.agency_suffix}
                                </p>
                            )}
                        </div>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="full_name">Nama lengkap</Label>
                        <Input
                            id="full_name"
                            value={data.full_name}
                            aria-invalid={!!errors.full_name}
                            onChange={(e) =>
                                setData('full_name', e.target.value)
                            }
                        />
                        {errors.full_name && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.full_name}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="level">Level</Label>
                        <Input
                            id="level"
                            value={data.level}
                            aria-invalid={!!errors.level}
                            onChange={(e) => setData('level', e.target.value)}
                        />
                        {errors.level && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.level}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="memorial_director_name">
                            Nama Memorial Director (opsional)
                        </Label>
                        <Input
                            id="memorial_director_name"
                            maxLength={255}
                            value={data.memorial_director_name}
                            aria-invalid={!!errors.memorial_director_name}
                            aria-describedby={
                                errors.memorial_director_name
                                    ? 'memorial_director_error'
                                    : undefined
                            }
                            onChange={(e) =>
                                setData(
                                    'memorial_director_name',
                                    e.target.value,
                                )
                            }
                        />
                        {errors.memorial_director_name && (
                            <p
                                id="memorial_director_error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.memorial_director_name}
                            </p>
                        )}
                    </div>

                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </form>

                {agency && (
                    <section className="panel space-y-3 p-5">
                        <h2 className="text-base font-semibold">
                            Hapus dari daftar
                        </h2>
                        <ConfirmPanel
                            label="Hapus peserta"
                            warning="Peserta ini tidak bisa lagi mendaftar gratis. Pemesanan yang sudah ada tidak berubah."
                            confirmLabel="Ya, hapus"
                            url={`/admin/eligibility/${agency.code}`}
                            method="delete"
                            destructive
                        />
                    </section>
                )}
            </div>
        </>
    );
}

Form.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
