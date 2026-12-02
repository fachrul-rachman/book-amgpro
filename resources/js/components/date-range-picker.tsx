import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { DayPicker } from 'react-day-picker';
import type { DateRange } from 'react-day-picker';
import { id } from 'react-day-picker/locale';
import 'react-day-picker/style.css';

import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

/** A range of whole days as YYYY-MM-DD text (what the server takes); empty text means "no limit". */
export type DayRange = { from: string; to: string };

const pad = (n: number) => String(n).padStart(2, '0');
const toIso = (d: Date) =>
    `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const fromIso = (s: string) => {
    const [y, m, d] = s.split('-').map(Number);

    return new Date(y, m - 1, d);
};
const show = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

function describe({ from, to }: DayRange): string {
    if (from && to) {
        return from === to
            ? show.format(fromIso(from))
            : `${show.format(fromIso(from))} – ${show.format(fromIso(to))}`;
    }

    if (from) {
        return `Mulai ${show.format(fromIso(from))}`;
    }

    return to ? `Sampai ${show.format(fromIso(to))}` : 'Semua tanggal';
}

function jakartaToday(): Date {
    const parts = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
    }).formatToParts(new Date());
    const part = (type: string) =>
        Number(parts.find((item) => item.type === type)?.value);

    return new Date(part('year'), part('month') - 1, part('day'));
}

function daysAgo(today: Date, days: number): string {
    return toIso(
        new Date(today.getFullYear(), today.getMonth(), today.getDate() - days),
    );
}

/**
 * One button that shows the chosen days and opens a calendar. Click a first day, then a last day (the same day
 * twice is one day); the range is applied as soon as it is complete. Native calendars cannot pick a range in one control.
 */
export function DateRangePicker({
    value,
    onChange,
    label,
    className,
}: {
    value: DayRange;
    onChange: (range: DayRange) => void;
    /** What the dates are about, e.g. "Tanggal daftar" (read aloud and shown in the popup). */
    label: string;
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    // The first day of a range being picked; nothing is applied until the last day is chosen.
    const [start, setStart] = useState<Date | null>(null);

    const chosen: DateRange | undefined = start
        ? { from: start, to: undefined }
        : value.from
          ? {
                from: fromIso(value.from),
                to: value.to ? fromIso(value.to) : undefined,
            }
          : undefined;

    function apply(range: DayRange) {
        setStart(null);
        setOpen(false);
        onChange(range);
    }

    function pick(day: Date) {
        if (!start) {
            setStart(day);

            return;
        }

        const [from, to] = day < start ? [day, start] : [start, day];
        apply({ from: toIso(from), to: toIso(to) });
    }

    const today = jakartaToday();
    const end = toIso(today);
    const presets: [string, () => DayRange][] = [
        ['Hari ini', () => ({ from: end, to: end })],
        [
            'Minggu ini',
            () => ({ from: daysAgo(today, (today.getDay() + 6) % 7), to: end }),
        ],
        ['7 hari', () => ({ from: daysAgo(today, 6), to: end })],
        ['30 hari', () => ({ from: daysAgo(today, 29), to: end })],
        ['Semua', () => ({ from: '', to: '' })],
    ];

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setStart(null);
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    className={className}
                    aria-label={`${label}: ${describe(value)}`}
                >
                    <CalendarDays aria-hidden="true" />
                    <span className="truncate">{describe(value)}</span>
                </Button>
            </PopoverTrigger>
            <PopoverContent>
                <p className="mb-2 text-sm font-medium">{label}</p>
                <div className="mb-2 flex flex-wrap gap-1">
                    {presets.map(([name, make]) => (
                        <Button
                            key={name}
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={() => apply(make())}
                        >
                            {name}
                        </Button>
                    ))}
                </div>
                <DayPicker
                    mode="range"
                    locale={id}
                    weekStartsOn={1}
                    selected={chosen}
                    onSelect={() => undefined}
                    onDayClick={pick}
                    today={today}
                    defaultMonth={chosen?.from ?? today}
                />
                <p
                    className="mt-1 text-center text-sm text-muted-foreground"
                    aria-live="polite"
                >
                    {start
                        ? 'Pilih tanggal terakhir (atau tanggal yang sama untuk satu hari).'
                        : 'Pilih tanggal pertama.'}
                </p>
            </PopoverContent>
        </Popover>
    );
}
