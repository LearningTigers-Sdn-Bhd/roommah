import { SelectBox } from '@/components/app/select-box';
import { useForm } from '@inertiajs/react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
export type Filter = {
    name: string;
    label: string;
    type?: 'date' | 'month' | 'search';
    options?: Record<string, string>;
    required?: boolean;
};
export function QueryForm({
    url,
    values,
    fields,
    submit = 'Apply filters',
}: {
    url: string;
    values: Record<string, string>;
    fields: Filter[];
    submit?: string;
}) {
    const form = useForm<Record<string, string>>(values);
    return (
        <form
            className="flex flex-wrap items-start gap-3 rounded-xl border bg-card p-4 print:hidden"
            onSubmit={(e) => {
                e.preventDefault();
                form.get(url, {
                    preserveScroll: true,
                    preserveState: 'errors',
                });
            }}
        >
            {fields.map(({ name, label, type, options, required }) => (
                <label
                    key={name}
                    className="grid min-w-0 gap-1 text-sm font-medium"
                >
                    {label}
                    {options ? (
                        <SelectBox
                            className="h-9 max-w-full rounded-md border bg-background px-2"
                            value={form.data[name] ?? ''}
                            required={required}
                            aria-invalid={!!form.errors[name]}
                            onChange={(e) => form.setData(name, e.target.value)}
                        >
                            {Object.entries(options).map(([value, text]) => (
                                <option value={value} key={value}>
                                    {text}
                                </option>
                            ))}
                        </SelectBox>
                    ) : (
                        <Input
                            type={type ?? 'search'}
                            value={form.data[name] ?? ''}
                            required={required}
                            aria-invalid={!!form.errors[name]}
                            onChange={(e) => form.setData(name, e.target.value)}
                        />
                    )}
                    <InputError message={form.errors[name]} />
                </label>
            ))}
            <Button className="mt-6" disabled={form.processing}>
                {submit}
            </Button>
            {form.processing && <Skeleton className="h-2 w-full" />}
            {Object.entries(form.errors)
                .filter(([name]) => !fields.some((f) => f.name === name))
                .map(([name, message]) => (
                    <InputError role="alert" key={name} message={message} />
                ))}
        </form>
    );
}
