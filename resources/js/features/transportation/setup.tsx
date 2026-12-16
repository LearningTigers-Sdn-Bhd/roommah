import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import routes from '@/routes/settings/transportation/routes';
import fares from '@/routes/settings/transportation/fares';
import vehicles from '@/routes/settings/transportation/vehicles';
import crew from '@/routes/settings/transportation/crew';
export function Setup({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const { currentProperty, supportAccess } = usePage().props;
    if (!currentProperty) return null;
    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title={title} />
            <PageHeader title={title} />
            <nav className="flex flex-wrap gap-1">
                {Object.entries({
                    Routes: routes,
                    Fares: fares,
                    Vehicles: vehicles,
                    Crew: crew,
                }).map(([name, api]) => (
                    <Button key={name} variant="outline" asChild>
                        <Link href={api.index(currentProperty.code)}>
                            {name}
                        </Link>
                    </Button>
                ))}
            </nav>
            <fieldset
                disabled={Boolean(supportAccess)}
                className="grid min-w-0 gap-4"
            >
                {children}
            </fieldset>
        </div>
    );
}
export function Editor({
    title,
    children,
    save,
    pending,
    errors,
    refusal,
    open = false,
}: {
    title: string;
    children: ReactNode;
    save: () => void;
    pending: boolean;
    errors: object;
    refusal?: string;
    open?: boolean;
}) {
    return (
        <Card className="min-w-0 p-4">
            <details open={open}>
                <summary className="cursor-pointer font-semibold">
                    {title}
                </summary>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        save();
                    }}
                >
                    <fieldset
                        disabled={pending}
                        className="mt-4 grid min-w-0 items-end gap-4 sm:grid-cols-2"
                    >
                        {children}
                        <p
                            className="text-destructive sm:col-span-2"
                            role="alert"
                        >
                            {refusal} {Object.values(errors).join(' ')}
                        </p>
                        <Button>{pending ? 'Saving…' : 'Save'}</Button>
                    </fieldset>
                </form>
            </details>
        </Card>
    );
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
            <select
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
            </select>
        </label>
    );
}
export type Vehicle = {
    id: number;
    name: string;
    mode: string;
    seats: number | null;
    registration: string | null;
    active: boolean;
};
