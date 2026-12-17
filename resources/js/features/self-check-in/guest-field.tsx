import { SelectBox } from '@/components/app/select-box';
import { usePage } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import InputError from '@/components/app/input-error';
import { Input } from '@/components/ui/input';
type Option = { value: string; label: string };
export function GuestField({
    label,
    name,
    errors,
    choices,
    ...props
}: ComponentProps<'input'> & {
    label: string;
    name: string;
    errors: Record<string, string[]>;
    choices?: Option[] | 'countries';
}) {
    const { countries } = usePage<{ countries: Option[] }>().props;
    const error = errors[name]?.[0];
    return (
        <label className="grid min-w-0 gap-1.5 font-medium">
            <span>
                {label}
                {props.required ? ' *' : ''}
            </span>
            {choices ? (
                <SelectBox
                    className="w-full min-w-0 rounded-md border bg-background px-3 text-base focus-visible:ring-2"
                    name={name}
                    required={props.required}
                    defaultValue={props.defaultValue?.toString()}
                    aria-invalid={!!error}
                >
                    <option value="">Choose…</option>
                    {(choices === 'countries' ? countries : choices).map(
                        (o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ),
                    )}
                </SelectBox>
            ) : (
                <Input {...props} name={name} aria-invalid={!!error} />
            )}
            <InputError message={error} />
        </label>
    );
}
