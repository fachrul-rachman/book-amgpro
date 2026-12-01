import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

import { FlashNotice } from '@/components/flash-notice';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { Flash } from '@/types/page';

type Account = { id: number; name: string; phone: string; is_active: boolean };

export default function Index({ accounts }: { accounts: Account[] }) {
    const { flash } = usePage<{ flash: Flash }>().props;

    function toggle(account: Account) {
        const action = account.is_active ? 'deactivate' : 'reactivate';
        router.post(
            `/admin/accounts/${account.id}/${action}`,
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Akun" />
            <div className="space-y-6">
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-xl font-semibold">Akun</h1>
                    <Button asChild>
                        <Link href="/admin/accounts/create">Tambah akun</Link>
                    </Button>
                </div>

                <FlashNotice message={flash.status} />

                <p className="text-sm text-muted-foreground">
                    Admin Acara bertugas di pintu masuk. Akun yang dinonaktifkan
                    langsung kehilangan akses, termasuk yang sedang masuk.
                </p>

                <div className="panel relative overflow-x-auto">
                    <table className="w-full min-w-[30rem] text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th scope="col" className="px-3 py-2">
                                    Nama
                                </th>
                                <th scope="col" className="px-3 py-2">
                                    Nomor telepon
                                </th>
                                <th scope="col" className="px-3 py-2">
                                    Status
                                </th>
                                <th scope="col" className="px-3 py-2">
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {accounts.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="p-6 text-center text-muted-foreground"
                                    >
                                        Belum ada akun Admin Acara.
                                    </td>
                                </tr>
                            )}
                            {accounts.map((a) => (
                                <tr key={a.id} className="border-t">
                                    <td className="px-3 py-2">{a.name}</td>
                                    <td className="px-3 py-2 font-mono">
                                        {a.phone}
                                    </td>
                                    <td className="px-3 py-2">
                                        <StatusBadge
                                            status={
                                                a.is_active
                                                    ? 'approved'
                                                    : 'cancelled'
                                            }
                                            label={
                                                a.is_active
                                                    ? 'Aktif'
                                                    : 'Nonaktif'
                                            }
                                        />
                                    </td>
                                    <td className="flex justify-end gap-2 px-3 py-2">
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link
                                                href={`/admin/accounts/${a.id}/edit`}
                                            >
                                                Ubah
                                                <span className="sr-only">
                                                    {' '}
                                                    {a.name}
                                                </span>
                                            </Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                a.is_active
                                                    ? 'destructive'
                                                    : 'outline'
                                            }
                                            onClick={() => toggle(a)}
                                        >
                                            {a.is_active
                                                ? 'Nonaktifkan'
                                                : 'Aktifkan'}
                                            <span className="sr-only">
                                                {' '}
                                                {a.name}
                                            </span>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

Index.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
