import { SelectBox } from '@/components/app/select-box';
import { Form, Link } from '@inertiajs/react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/admin/mail-log';
export type Filters = {
    filters: {
        search: string | null;
        property: number | null;
        status: string | null;
        from: string | null;
        to: string | null;
    };
    properties: { value: number; label: string }[];
    statuses: { value: string; label: string }[];
};
export function MailFilters({ filters, properties, statuses }: Filters) {
    return (
        <Form
            action={index()}
            className="grid min-w-0 gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2 lg:grid-cols-3"
        >
            {({ errors, processing }) => (
                <>
                    <label className="grid gap-1">
                        Subject or exact email
                        <Input
                            type="search"
                            name="search"
                            defaultValue={filters.search ?? ''}
                            maxLength={255}
                        />
                        <InputError message={errors.search} />
                    </label>
                    {(['property', 'status'] as const).map((field) => (
                        <label
                            key={field}
                            className="grid min-w-0 gap-1 capitalize"
                        >
                            {field}
                            <SelectBox
                                className="min-w-0 rounded-md border bg-background p-2"
                                name={field}
                                defaultValue={filters[field] ?? ''}
                            >
                                <option value="">All</option>
                                {(field === 'property'
                                    ? properties
                                    : statuses
                                ).map((o) => (
                                    <option value={o.value} key={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </SelectBox>
                            <InputError message={errors[field]} />
                        </label>
                    ))}
                    {(['from', 'to'] as const).map((field) => (
                        <label key={field} className="grid gap-1 capitalize">
                            {field} (UTC)
                            <Input
                                type="date"
                                min="2000-01-01"
                                name={field}
                                defaultValue={filters[field] ?? ''}
                            />
                            <InputError message={errors[field]} />
                        </label>
                    ))}
                    <div className="flex items-end gap-2">
                        <Button disabled={processing}>Filter</Button>
                        <Button variant="outline" asChild>
                            <Link href={index()}>Clear</Link>
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
