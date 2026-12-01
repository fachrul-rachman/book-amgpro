const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});
const count = new Intl.NumberFormat('id-ID');
const percent = new Intl.NumberFormat('id-ID', {
    style: 'percent',
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});

export const formatRupiah = (amount: number): string => rupiah.format(amount);

export const formatCount = (value: number): string => count.format(value);

/** A metric value by its kind; null (nothing to divide by) reads as N/A. */
export function formatMetric(value: number | null, kind: string): string {
    if (value === null) {
        return 'N/A';
    }

    if (kind === 'idr') {
        return formatRupiah(value);
    }

    return kind === 'percent' ? percent.format(value) : formatCount(value);
}
