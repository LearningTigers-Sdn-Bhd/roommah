import { SelectBox } from '@/components/app/select-box';
import { usePage } from '@inertiajs/react';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
export type FieldSpec = {
    name: string;
    label: string;
    type?:
        | 'text'
        | 'email'
        | 'month'
        | 'date'
        | 'number'
        | 'money'
        | 'checkbox'
        | 'textarea'
        | 'password'
        | 'tel';
    options?: Record<string, string>;
    required?: boolean;
    maxLength?: number;
    min?: number;
    max?: number;
    hint?: string;
};
export function OfficeField({
    field,
    value,
    error,
    change,
}: {
    field: FieldSpec;
    value: string | boolean | number | null;
    error?: string;
    change: (value: string | boolean) => void;
}) {
    const { propertyCurrency, currencyDecimals } = usePage().props;
    const { name, label, type, options, hint, required, maxLength, min, max } =
        field;
    const props = { name, required, 'aria-invalid': !!error };
    const text = String(value ?? '');
    return (
        <label className="grid min-w-0 gap-1.5 text-sm font-medium">
            <span>
                {type === 'checkbox' && (
                    <input
                        className="mr-2 size-4 align-middle"
                        {...props}
                        type="checkbox"
                        checked={!!value}
                        onChange={(e) => change(e.target.checked)}
                    />
                )}
                {label}
                {required ? ' *' : ''}
            </span>
            {options ? (
                <SelectBox
                    {...props}
                    className="h-9 min-w-0 rounded-md border bg-background px-2"
                    value={text}
                    onChange={(e) => change(e.target.value)}
                >
                    {Object.entries(options).map(([key, name]) => (
                        <option key={key} value={key}>
                            {name}
                        </option>
                    ))}
                </SelectBox>
            ) : type === 'textarea' ? (
                <Textarea
                    {...props}
                    maxLength={maxLength}
                    value={text}
                    onChange={(e) => change(e.target.value)}
                />
            ) : type === 'money' ? (
                <MoneyInput
                    {...props}
                    value={text}
                    currency={propertyCurrency!}
                    decimals={currencyDecimals!}
                    onValueChange={change}
                />
            ) : type !== 'checkbox' ? (
                <Input
                    {...props}
                    value={text}
                    type={type ?? 'text'}
                    maxLength={maxLength}
                    min={min}
                    max={max}
                    autoComplete={
                        type === 'password' ? 'new-password' : undefined
                    }
                    onChange={(e) => change(e.target.value)}
                />
            ) : null}
            {hint && (
                <span className="text-xs font-normal text-muted-foreground">
                    {hint}
                </span>
            )}
            <InputError message={error} />
        </label>
    );
}
