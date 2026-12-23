import { CircleAlert, CircleCheck, Clock3, TriangleAlert } from 'lucide-react';

const notes = {
    queued: {
        label: 'Sedang memeriksa lampiran',
        icon: Clock3,
        tone: 'text-muted-foreground',
    },
    matched: {
        label: 'Nominal sesuai',
        icon: CircleCheck,
        tone: 'text-green-800 dark:text-green-300',
    },
    amount_mismatch: {
        label: 'Nominal berbeda',
        icon: CircleAlert,
        tone: 'text-red-700 dark:text-red-300',
    },
    not_transfer: {
        label: 'Lampiran diduga bukan bukti transfer',
        icon: CircleAlert,
        tone: 'text-red-700 dark:text-red-300',
    },
    manual_review: {
        label: 'Perlu cek manual',
        icon: TriangleAlert,
        tone: 'text-amber-800 dark:text-amber-300',
    },
};

export type PaymentProofReviewStatus = keyof typeof notes;

export function PaymentProofNote({
    status,
}: {
    status: PaymentProofReviewStatus;
}) {
    const { label, icon: Icon, tone } = notes[status];

    return (
        <span
            className={`flex items-start gap-1.5 text-xs font-medium ${tone}`}
        >
            <Icon className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
            <span>{label}</span>
        </span>
    );
}
