import { Head, Link } from '@inertiajs/react';
import { CalendarDays, Check, LifeBuoy, MapPin, Ticket } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

type Props = {
    kind: 'paid' | 'free';
    whatsapp: boolean;
    event: { name: string | null };
    info: {
        date: string | null;
        location: string | null;
        help_contact: string | null;
    };
};

type Step = { title: string; text: string };

// The first step is always done: the registration has been received. The rest is what happens next.
function stepsFor(
    whatsapp: boolean,
): Record<Props['kind'], { lead: string; steps: Step[] }> {
    const destination = whatsapp ? 'email dan WhatsApp' : 'email';

    return {
        paid: {
            lead: 'Bukti transfer Anda sudah kami terima dan sedang diperiksa panitia.',
            steps: [
                {
                    title: 'Bukti transfer diterima',
                    text: 'Pendaftaran Anda sudah masuk.',
                },
                {
                    title: 'Panitia memeriksa pembayaran',
                    text: 'Anda tidak perlu mengirim apa pun lagi.',
                },
                {
                    title: `Tiket (QR) dikirim lewat ${destination}`,
                    text: `Tiket dikirim lewat ${destination} setelah pembayaran disetujui panitia. Simpan QR untuk masuk ke acara.`,
                },
            ],
        },
        free: {
            lead: `Pendaftaran Anda berhasil. Tiket sedang dikirim lewat ${destination}.`,
            steps: [
                {
                    title: 'Pendaftaran diterima',
                    text: 'Kode agency Anda sudah terdaftar.',
                },
                {
                    title: `Tiket (QR) dikirim lewat ${destination}`,
                    text: `Tiket dikirim lewat ${destination} yang Anda isi, biasanya dalam beberapa menit.`,
                },
                {
                    title: 'Tunjukkan QR di pintu masuk',
                    text: 'Simpan tiket tersebut, lalu tunjukkan QR-nya saat masuk ke acara.',
                },
            ],
        },
    };
}

function Burst() {
    return (
        <div className="burst" aria-hidden="true">
            {Array.from({ length: 8 }, (_, n) => (
                <i key={n} style={{ '--a': `${n * 45}deg` } as CSSProperties} />
            ))}
        </div>
    );
}

export default function Done({ kind, whatsapp, event, info }: Props) {
    const { lead, steps } = stepsFor(whatsapp)[kind];
    const details = [
        { icon: Ticket, label: 'Acara', value: event.name },
        { icon: CalendarDays, label: 'Tanggal', value: info.date },
        { icon: MapPin, label: 'Lokasi', value: info.location },
    ].filter((row) => row.value);

    return (
        <>
            <Head title="Pendaftaran diterima" />

            <section className="space-y-4 text-center">
                <div className="relative mx-auto grid size-28 place-items-center">
                    <Burst />
                    <div className="success-glow grid size-24 place-items-center rounded-full bg-linear-to-b from-gold-light to-[#e39a0a] text-[#1b0509] shadow-[0_0_50px_-5px_rgb(245_185_28/0.6)]">
                        <svg
                            viewBox="0 0 52 52"
                            className="size-14"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="5"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            aria-hidden="true"
                        >
                            <path
                                className="check-path"
                                pathLength={1}
                                d="M14 27l8 8 16-17"
                            />
                        </svg>
                    </div>
                </div>
                <h1 className="bg-linear-to-b from-[#fff3b0] via-gold-light to-[#e39a0a] bg-clip-text text-3xl font-extrabold tracking-tight text-transparent sm:text-4xl">
                    Pendaftaran diterima
                </h1>
                <p className="mx-auto max-w-md text-muted-foreground">{lead}</p>
            </section>

            <section
                aria-labelledby="next-steps"
                className="brand-card rise p-5 [--d:600ms] sm:p-6"
            >
                <h2 id="next-steps" className="mb-5 text-lg font-semibold">
                    Langkah berikutnya
                </h2>
                <ol>
                    {steps.map((step, i) => {
                        const done = i === 0;

                        return (
                            <li
                                key={step.title}
                                className="rise flex gap-4 [--d:800ms]"
                                style={{ '--i': i } as CSSProperties}
                            >
                                <div className="flex flex-col items-center">
                                    <span
                                        className={cn(
                                            'grid size-8 shrink-0 place-items-center rounded-full border text-sm font-bold',
                                            done
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-primary/50 text-gold-light',
                                        )}
                                    >
                                        {done ? (
                                            <Check
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            i + 1
                                        )}
                                        {done && (
                                            <span className="sr-only">
                                                Selesai:
                                            </span>
                                        )}
                                    </span>
                                    {i < steps.length - 1 && (
                                        <span
                                            className="my-1 w-px flex-1 bg-border"
                                            aria-hidden="true"
                                        />
                                    )}
                                </div>
                                <div
                                    className={
                                        i < steps.length - 1 ? 'pb-6' : ''
                                    }
                                >
                                    <p className="font-semibold">
                                        {step.title}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {step.text}
                                    </p>
                                </div>
                            </li>
                        );
                    })}
                </ol>
                <p className="mt-5 rounded-lg bg-muted p-3 text-sm">
                    Belum menerima email dalam beberapa menit? Periksa folder
                    spam, atau hubungi panitia.
                </p>
            </section>

            {(details.length > 0 || info.help_contact) && (
                <section
                    aria-labelledby="event-details"
                    className="brand-card rise p-5 [--d:1100ms] sm:p-6"
                >
                    <h2
                        id="event-details"
                        className="mb-4 text-lg font-semibold"
                    >
                        Detail acara
                    </h2>
                    <dl className="space-y-3">
                        {details.map(({ icon: Icon, label, value }) => (
                            <Row key={label} icon={<Icon />} label={label}>
                                {value}
                            </Row>
                        ))}
                        {info.help_contact && (
                            <Row icon={<LifeBuoy />} label="Bantuan">
                                {info.help_contact}
                            </Row>
                        )}
                    </dl>
                </section>
            )}

            <div className="text-center">
                <Button asChild variant="outline" className="h-11 px-5">
                    <Link href="/">Kembali ke halaman pendaftaran</Link>
                </Button>
            </div>
        </>
    );
}

Done.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;

function Row({
    icon,
    label,
    children,
}: {
    icon: ReactNode;
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="flex items-start gap-3">
            <span
                className="mt-0.5 grid size-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-gold-light [&_svg]:size-4"
                aria-hidden="true"
            >
                {icon}
            </span>
            <div>
                <dt className="text-sm text-muted-foreground">{label}</dt>
                <dd className="font-medium">{children}</dd>
            </div>
        </div>
    );
}
