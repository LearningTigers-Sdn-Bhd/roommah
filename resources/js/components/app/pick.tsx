import { SelectBox } from '@/components/app/select-box';
export type Choice = { value: string; label: string };

export function choices(items: Choice[]) {
    return items.map((o) => ({ id: o.value, name: o.label }));
}

export function Pick({
    label,
    value,
    options,
    onChange,
    optional = false,
}: {
    label: string;
    value: string | number | null;
    options: { id: string | number; name: string }[];
    onChange: (v: string) => void;
    optional?: boolean;
}) {
    return (
        <label>
            {label}
            <SelectBox
                className="block h-9 w-full rounded-md border bg-background px-2"
                required={!optional}
                value={value ?? ''}
                onChange={(e) => onChange(e.target.value)}
            >
                {optional && <option value="">None</option>}
                {value &&
                    !options.some((o) => String(o.id) === String(value)) && (
                        <option value={value}>Unavailable · {value}</option>
                    )}
                {options.map((o) => (
                    <option key={o.id} value={o.id}>
                        {o.name}
                    </option>
                ))}
            </SelectBox>
        </label>
    );
}
