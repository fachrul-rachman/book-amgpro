import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';

export type AgencyPrefix = 'AZHR' | 'BASIC';

type Props = {
    prefix: AgencyPrefix;
    onPrefixChange: (prefix: AgencyPrefix) => void;
    value: string;
    onChange: (value: string) => void;
    invalid?: boolean;
    disabled?: boolean;
};

/** The prefix and numeric suffix form one code. Keep the suffix as text to preserve leading zeros. */
export function AgencyCodeInput({
    prefix,
    onPrefixChange,
    value,
    onChange,
    invalid,
    disabled,
}: Props) {
    return (
        <>
            <Label htmlFor="agency_suffix">Kode agency</Label>
            <div className="flex">
                <Label htmlFor="agency_prefix" className="sr-only">
                    Awalan kode agency
                </Label>
                <NativeSelect
                    id="agency_prefix"
                    name="agency_prefix"
                    className="h-11 w-auto shrink-0 rounded-r-none border-r-0 bg-muted px-3 text-base font-semibold text-gold-light focus-visible:z-10"
                    value={prefix}
                    disabled={disabled}
                    aria-describedby="agency_hint agency_error"
                    onChange={(e) =>
                        onPrefixChange(e.target.value as AgencyPrefix)
                    }
                >
                    <option value="AZHR">AZHR</option>
                    <option value="BASIC">BASIC</option>
                </NativeSelect>
                <Input
                    id="agency_suffix"
                    name="agency_suffix"
                    className="h-11 min-w-0 flex-1 rounded-l-none focus-visible:z-10"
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
                Pilih awalan kode Anda, lalu isi angka termasuk angka 0 di depan
                jika ada.
            </p>
        </>
    );
}
