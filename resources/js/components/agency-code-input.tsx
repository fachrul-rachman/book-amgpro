import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    value: string;
    onChange: (value: string) => void;
    invalid?: boolean;
    disabled?: boolean;
};

/** The numeric part of an agency code: AZHR is fixed, only digits are accepted, leading zeros are kept (it is text). */
export function AgencyCodeInput({ value, onChange, invalid, disabled }: Props) {
    return (
        <>
            <Label htmlFor="agency_suffix">Kode agency</Label>
            <div className="flex">
                <span
                    className="flex items-center rounded-l-lg border border-r-0 border-input bg-muted px-4 text-base font-semibold text-gold-light"
                    aria-hidden="true"
                >
                    AZHR
                </span>
                <Input
                    id="agency_suffix"
                    className="h-11 rounded-l-none"
                    inputMode="numeric"
                    pattern="[0-9]*"
                    maxLength={10}
                    autoComplete="off"
                    required
                    disabled={disabled}
                    aria-describedby="agency_hint agency_error"
                    aria-invalid={invalid}
                    value={value}
                    onChange={(e) =>
                        onChange(e.target.value.replace(/\D/g, ''))
                    }
                />
            </div>
            <p id="agency_hint" className="text-sm text-muted-foreground">
                Isi angka setelah AZHR, termasuk angka 0 di depan jika ada.
            </p>
        </>
    );
}
