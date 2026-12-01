import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function Login() {
    const [showPassword, setShowPassword] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        phone: '',
        password: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/login', { onFinish: () => reset('password') });
    }

    return (
        <>
            <Head title="Masuk" />
            <main className="flex min-h-screen items-center justify-center p-4">
                <form
                    onSubmit={submit}
                    className="panel w-full max-w-sm space-y-5 p-6"
                    noValidate
                >
                    <div className="flex items-center gap-3">
                        <span
                            aria-hidden="true"
                            className="grid size-10 place-items-center rounded-xl bg-primary text-base font-bold text-primary-foreground"
                        >
                            AP
                        </span>
                        <div>
                            <h1 className="text-xl leading-tight font-semibold">
                                Masuk
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                AMG Pro
                            </p>
                        </div>
                    </div>

                    {errors.phone && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.phone}
                        </p>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="phone">Nomor telepon</Label>
                        <Input
                            id="phone"
                            className="h-10"
                            type="tel"
                            inputMode="tel"
                            autoComplete="username"
                            autoFocus
                            required
                            aria-invalid={!!errors.phone}
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                        />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="password">Kata sandi</Label>
                        <div className="relative">
                            <Input
                                id="password"
                                type={showPassword ? 'text' : 'password'}
                                autoComplete="current-password"
                                required
                                aria-invalid={!!errors.password}
                                className="h-10 pr-10"
                                value={data.password}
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
                        {errors.password && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.password}
                            </p>
                        )}
                    </div>

                    <Button
                        type="submit"
                        className="h-10 w-full text-base font-semibold"
                        disabled={processing}
                    >
                        {processing ? 'Memproses…' : 'Masuk'}
                    </Button>
                </form>
            </main>
        </>
    );
}
