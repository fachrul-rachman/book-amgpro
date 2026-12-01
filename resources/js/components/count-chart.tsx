import {
    Bar,
    BarChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import { formatCount } from '@/lib/format';

export type ChartPoint = {
    key: string;
    label: string;
    full: string;
    total: number;
};

const BAR = '#046bd2';

// A chart that animates is pleasant; one that moves for someone who asked for less motion is not.
const reduceMotion =
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Bars of one count per day (or hour). It is fed the already-added-up points (never one row per booking), so
 * it stays light however many participants there are. A hidden table repeats the numbers for screen readers.
 */
export function CountChart({
    points,
    unit,
    caption,
}: {
    points: ChartPoint[];
    /** What is counted, e.g. "pendaftar" (shown in the tooltip). */
    unit: string;
    /** Read by screen readers as the name of the chart and its table. */
    caption: string;
}) {
    if (points.length === 0) {
        return (
            <p className="grid h-48 place-items-center rounded-lg bg-muted/60 text-sm text-muted-foreground">
                Belum ada data pada rentang tanggal ini.
            </p>
        );
    }

    return (
        <div>
            <div role="img" aria-label={caption} className="h-72 w-full">
                <ResponsiveContainer width="100%" height="100%">
                    <BarChart
                        data={points}
                        margin={{ top: 8, right: 8, bottom: 0, left: 0 }}
                        barCategoryGap="20%"
                    >
                        <CartesianGrid
                            vertical={false}
                            stroke="#e2e8f0"
                            strokeDasharray="3 3"
                        />
                        <XAxis
                            dataKey="label"
                            tickLine={false}
                            axisLine={{ stroke: '#cbd5e1' }}
                            tick={{ fill: '#5b6b82', fontSize: 12 }}
                            minTickGap={14}
                            interval="preserveStartEnd"
                        />
                        <YAxis
                            allowDecimals={false}
                            tickLine={false}
                            axisLine={false}
                            width={32}
                            tick={{ fill: '#5b6b82', fontSize: 12 }}
                        />
                        <Tooltip
                            cursor={{ fill: '#e1ebf8' }}
                            content={({ active, payload }) => {
                                const point = payload?.[0]?.payload as
                                    | ChartPoint
                                    | undefined;

                                return active && point ? (
                                    <div className="panel px-3 py-2 text-sm">
                                        <p className="font-medium">
                                            {point.full}
                                        </p>
                                        <p>
                                            {formatCount(point.total)} {unit}
                                        </p>
                                    </div>
                                ) : null;
                            }}
                        />
                        <Bar
                            dataKey="total"
                            fill={BAR}
                            radius={[4, 4, 0, 0]}
                            isAnimationActive={!reduceMotion}
                        />
                    </BarChart>
                </ResponsiveContainer>
            </div>

            <table className="sr-only">
                <caption>{caption}</caption>
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Jumlah {unit}</th>
                    </tr>
                </thead>
                <tbody>
                    {points.map((point) => (
                        <tr key={point.key}>
                            <th scope="row">{point.full}</th>
                            <td>{point.total}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
