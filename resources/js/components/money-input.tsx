import { Input } from '@/components/ui/input';

const group = new Intl.NumberFormat('id-ID');

/**
 * A rupiah amount typed as digits only and shown with thousand dots ("100.000"). Empty while the amount is 0, so
 * typing never leaves a leading zero behind (a number field cannot do that: it keeps the "0" you see).
 */
export function MoneyInput({
    id,
    value,
    onChange,
    invalid,
}: {
    id: string;
    value: number;
    onChange: (amount: number) => void;
    invalid?: boolean;
}) {
    return (
        <div className="relative">
            <span
                aria-hidden="true"
                className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground"
            >
                Rp
            </span>
            <Input
                id={id}
                type="text"
                inputMode="numeric"
                autoComplete="off"
                placeholder="0"
                aria-invalid={invalid}
                className="pl-9 tabular-nums"
                value={value > 0 ? group.format(value) : ''}
                onChange={(e) => {
                    const digits = e.target.value.replace(/\D/g, '');
                    // Beyond 12 digits (a trillion rupiah) is a slip, not a price.
                    onChange(digits === '' ? 0 : Number(digits.slice(0, 12)));
                }}
            />
        </div>
    );
}
