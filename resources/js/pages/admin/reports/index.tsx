import { Head, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';

import { CountChart } from '@/components/count-chart';
import type { ChartPoint } from '@/components/count-chart';
import { DateRangePicker } from '@/components/date-range-picker';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/app-layout';
import { formatCount, formatMetric } from '@/lib/format';
import { cn } from '@/lib/utils';

type Filters = {
    status: string;
    ticket: string;
    from: string;
    to: string;
    att_from: string;
    att_to: string;
};

type Metric = {
    key: string;
    label: string;
    definition: string;
    kind: string;
    value: number | null;
    of: number | null;
};

type Props = {
    filters: Filters;
    statuses: { value: string; label: string }[];
    tickets: { value: string; label: string }[];
    metrics: Metric[];
    byTicket: { label: string; registrants: number }[];
    registrations: ChartPoint[];
    attendanceMetrics: Metric[];
    attendance: {
        granularity: 'day' | 'hour';
        total: number;
        points: ChartPoint[];
    };
};

type Tab = 'bookings' | 'attendance';

const TABS: [Tab, string][] = [
    ['bookings', 'Pemesanan'],
    ['attendance', 'Kehadiran'],
];

function query(filters: Filters): string {
    return new URLSearchParams(
        Object.entries(filters).filter(([, value]) => value !== ''),
    ).toString();
}

function Figure({
    metric,
    detail,
    className,
}: {
    metric: Metric;
    detail?: string;
    className?: string;
}) {
    return (
        <div className={cn('panel p-4', className)}>
            <dt className="text-sm text-muted-foreground">{metric.label}</dt>
            <dd className="mt-1 text-2xl font-bold tabular-nums">
                {formatMetric(metric.value, metric.kind)}
            </dd>
            {detail && (
                <dd className="mt-0.5 text-sm text-muted-foreground">
                    {detail}
                </dd>
            )}
        </div>
    );
}

export default function Reports({
    filters,
    statuses,
    tickets,
    metrics,
    byTicket,
    registrations,
    attendanceMetrics,
    attendance,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [tab, setTab] = useState<Tab>('bookings');
    const [selection, setSelection] = useState(filters);
    const latest = useRef(filters);
    const tabButtons = useRef<Record<string, HTMLButtonElement | null>>({});

    const by = (list: Metric[], key: string) =>
        list.find((metric) => metric.key === key);
    const search = query(selection);
    const exportUrl = `/admin/reports/export${search ? `?${search}` : ''}`;
    const registeredInRange = registrations.reduce(
        (sum, p) => sum + p.total,
        0,
    );
    const widest = Math.max(1, ...byTicket.map((row) => row.registrants));

    // A date range applies at once; the other tab's range is kept as it was.
    function visit(values: Partial<Filters>) {
        const merged = { ...latest.current, ...values };
        latest.current = merged;
        setSelection(merged);
        router.get(
            '/admin/reports',
            Object.fromEntries(
                Object.entries(merged).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function moveTab(event: KeyboardEvent, index: number) {
        const step =
            event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;

        if (step !== 0) {
            const next = TABS[(index + step + TABS.length) % TABS.length][0];
            setTab(next);
            tabButtons.current[next]?.focus();
        }
    }

    const present = by(attendanceMetrics, 'present');
    const notPresent = by(attendanceMetrics, 'not_present');
    const rate = by(attendanceMetrics, 'attendance_rate');
    const money = ['receipts', 'cancelled_amount', 'active_revenue']
        .map((key) => by(metrics, key))
        .filter((metric): metric is Metric => metric !== undefined);

    const ticketFilter = (
        <NativeSelect
            aria-label="Jenis tiket"
            className="h-9 w-auto"
            value={selection.ticket}
            onChange={(e) => visit({ ticket: e.target.value })}
        >
            <option value="">Semua jenis tiket</option>
            {tickets.map(({ value, label }) => (
                <option key={value} value={value}>
                    {label}
                </option>
            ))}
        </NativeSelect>
    );

    return (
        <>
            <Head title="Laporan" />
            <div className="mx-auto max-w-5xl space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Laporan</h1>
                    <Button asChild variant="outline" className="bg-card">
                        <a href={exportUrl}>
                            <Download aria-hidden="true" /> Unduh Excel
                        </a>
                    </Button>
                </div>

                {errors.export && (
                    <p role="alert" className="text-sm text-destructive">
                        {errors.export}
                    </p>
                )}
                {Object.entries(errors)
                    .filter(([key]) => key !== 'export')
                    .map(([key, message]) => (
                        <p
                            key={key}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {message}
                        </p>
                    ))}

                <div
                    role="tablist"
                    aria-label="Jenis laporan"
                    className="inline-flex gap-1 rounded-xl bg-muted p-1"
                >
                    {TABS.map(([id, label], index) => (
                        <button
                            key={id}
                            ref={(el) => {
                                tabButtons.current[id] = el;
                            }}
                            type="button"
                            role="tab"
                            id={`tab-${id}`}
                            aria-selected={tab === id}
                            aria-controls={`panel-${id}`}
                            tabIndex={tab === id ? 0 : -1}
                            onClick={() => setTab(id)}
                            onKeyDown={(e) => moveTab(e, index)}
                            className={cn(
                                'h-9 rounded-lg px-5 text-sm font-medium transition-colors focus-visible:ring-3 focus-visible:ring-ring/40 focus-visible:outline-none',
                                tab === id
                                    ? 'bg-card text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'bookings' && (
                    <section
                        role="tabpanel"
                        id="panel-bookings"
                        aria-labelledby="tab-bookings"
                        className="space-y-5"
                    >
                        <div className="flex flex-wrap gap-2">
                            <NativeSelect
                                aria-label="Status pemesanan"
                                className="h-9 w-auto"
                                value={selection.status}
                                onChange={(e) =>
                                    visit({ status: e.target.value })
                                }
                            >
                                <option value="">Semua status</option>
                                {statuses.map(({ value, label }) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                            {ticketFilter}
                            <DateRangePicker
                                label="Tanggal daftar (WIB)"
                                className="h-9 bg-card"
                                value={{
                                    from: selection.from,
                                    to: selection.to,
                                }}
                                onChange={({ from, to }) => visit({ from, to })}
                            />
                        </div>

                        <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            {[
                                'registrants',
                                'pending',
                                'valid_tickets',
                                'active_revenue',
                            ].map((key) => {
                                const metric = by(metrics, key);

                                return metric ? (
                                    <Figure key={key} metric={metric} />
                                ) : null;
                            })}
                        </dl>

                        <div className="panel space-y-3 p-5">
                            <h2 className="text-base font-semibold">
                                Pendaftaran per hari
                            </h2>
                            <CountChart
                                points={registrations}
                                unit="pendaftar"
                                caption={`Pendaftaran per hari, ${formatCount(registeredInRange)} pendaftar`}
                            />
                        </div>

                        {byTicket.length > 0 && (
                            <div className="panel space-y-3 p-5">
                                <h2 className="text-base font-semibold">
                                    Pendaftar per jenis tiket
                                </h2>
                                <ul className="space-y-3">
                                    {byTicket.map((row) => (
                                        <li key={row.label}>
                                            <div className="mb-1 flex justify-between text-sm">
                                                <span>{row.label}</span>
                                                <span className="font-semibold tabular-nums">
                                                    {formatCount(
                                                        row.registrants,
                                                    )}
                                                </span>
                                            </div>
                                            <div
                                                className="h-3 rounded-full bg-muted"
                                                aria-hidden="true"
                                            >
                                                <div
                                                    className="h-full rounded-full bg-primary"
                                                    style={{
                                                        width: `${(row.registrants / widest) * 100}%`,
                                                    }}
                                                />
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        <details className="panel p-5">
                            <summary className="cursor-pointer text-base font-semibold">
                                Rincian uang
                            </summary>
                            <dl className="mt-4 space-y-4">
                                {money.map((metric) => (
                                    <div key={metric.key}>
                                        <div className="flex justify-between gap-4">
                                            <dt className="font-medium">
                                                {metric.label}
                                            </dt>
                                            <dd className="font-semibold tabular-nums">
                                                {formatMetric(
                                                    metric.value,
                                                    metric.kind,
                                                )}
                                            </dd>
                                        </div>
                                        <dd className="text-sm text-muted-foreground">
                                            {metric.definition}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </details>
                    </section>
                )}

                {tab === 'attendance' && (
                    <section
                        role="tabpanel"
                        id="panel-attendance"
                        aria-labelledby="tab-attendance"
                        className="space-y-5"
                    >
                        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            {present && <Figure metric={present} />}
                            {notPresent && <Figure metric={notPresent} />}
                            {rate && (
                                <Figure
                                    className="col-span-2 sm:col-span-1"
                                    metric={rate}
                                    detail={
                                        rate.of !== null && rate.value !== null
                                            ? `${formatCount(present?.value ?? 0)} dari ${formatCount(rate.of)} tiket valid`
                                            : 'Belum ada tiket valid'
                                    }
                                />
                            )}
                        </dl>

                        <div className="panel space-y-3 p-5">
                            <div className="flex flex-wrap gap-2">
                                {ticketFilter}
                                <DateRangePicker
                                    label="Tanggal check-in"
                                    className="h-9 bg-card"
                                    value={{
                                        from: selection.att_from,
                                        to: selection.att_to,
                                    }}
                                    onChange={({ from, to }) =>
                                        visit({ att_from: from, att_to: to })
                                    }
                                />
                            </div>
                            <h2 className="text-base font-semibold">
                                Check-in per{' '}
                                {attendance.granularity === 'hour'
                                    ? 'jam'
                                    : 'hari'}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {formatCount(attendance.total)} check-in
                                {selection.att_from || selection.att_to
                                    ? ' pada tanggal yang dipilih'
                                    : ' seluruhnya'}
                                .
                                {attendance.granularity === 'day' &&
                                    ' Pilih satu hari untuk melihat per jam.'}
                            </p>
                            <CountChart
                                points={attendance.points}
                                unit="check-in"
                                caption={`Check-in per ${attendance.granularity === 'hour' ? 'jam' : 'hari'}, ${formatCount(attendance.total)} check-in`}
                            />
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

Reports.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
