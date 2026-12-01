import { Head, Link, useForm } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';

type Props = {
    account: { id: number; name: string; phone: string } | null;
};

export default function Form({ account }: Props) {
    const [showPassword, setShowPassword] = useState(false);
    const { data, setData, post, put, processing, errors } = useForm({
        name: account?.name ?? '',
        phone: account?.phone ?? '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (account) {
            put(`/admin/accounts/${account.id}`);
        } else {
            post('/admin/accounts');
        }
    }

    return (
        <>
            <Head title={account ? 'Ubah akun' : 'Tambah akun'} />
            <form
                onSubmit={submit}
                className="panel max-w-md space-y-5 p-5 sm:p-6"
                noValidate
            >
                <div>
                    <Link
                        href="/admin/accounts"
                        className="text-sm underline underline-offset-4"
                    >
                        ← Kembali ke daftar
                    </Link>
                    <h1 className="mt-2 text-xl font-semibold">
                        {account
                            ? 'Ubah akun Admin Acara'
                            : 'Tambah akun Admin Acara'}
                    </h1>
                </div>

                <div className="space-y-2">
                    <Label htmlFor="name">Nama lengkap</Label>
                    <Input
                        id="name"
                        value={data.name}
                        aria-invalid={!!errors.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                    {errors.name && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.name}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label htmlFor="phone">Nomor telepon (untuk login)</Label>
                    <Input
                        id="phone"
                        type="tel"
                        inputMode="tel"
                        value={data.phone}
                        aria-invalid={!!errors.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                    />
                    {errors.phone && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.phone}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label htmlFor="password">
                        {account
                            ? 'Kata sandi baru (kosongkan jika tidak diganti)'
                            : 'Kata sandi'}
                    </Label>
                    <div className="relative">
                        <Input
                            id="password"
                            type={showPassword ? 'text' : 'password'}
                            autoComplete="new-password"
                            className="pr-10"
                            value={data.password}
                            aria-invalid={!!errors.password}
                            aria-describedby="password_hint"
                            onChange={(e) =>
                                setData('password', e.target.value)
                            }
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="absolute inset-y-0 right-0"
                            aria-label={
                                showPassword
                                    ? 'Sembunyikan kata sandi'
                                    : 'Tampilkan kata sandi'
                            }
                            aria-pressed={showPassword}
                            onClick={() => setShowPassword(!showPassword)}
                        >
                            {showPassword ? <EyeOff /> : <Eye />}
                        </Button>
                    </div>
                    <p
                        id="password_hint"
                        className="text-sm text-muted-foreground"
                    >
                        Minimal 12 karakter.
                    </p>
                    {errors.password && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.password}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label htmlFor="password_confirmation">
                        Ulangi kata sandi
                    </Label>
                    <Input
                        id="password_confirmation"
                        type={showPassword ? 'text' : 'password'}
                        autoComplete="new-password"
                        value={data.password_confirmation}
                        onChange={(e) =>
                            setData('password_confirmation', e.target.value)
                        }
                    />
                </div>

                <Button type="submit" disabled={processing}>
                    {processing ? 'Menyimpan…' : 'Simpan'}
                </Button>
            </form>
        </>
    );
}

Form.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
