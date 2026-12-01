import { CircleCheck } from 'lucide-react';

/** The one-line confirmation after an action ("Data peserta disimpan."), green because it means "done". */
export function FlashNotice({ message }: { message: string | null }) {
    if (!message) {
        return null;
    }

    return (
        <p
            role="status"
            className="flex items-start gap-2 rounded-lg border border-green-300 bg-green-50 p-3 text-sm text-green-900"
        >
            <CircleCheck
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            {message}
        </p>
    );
}
