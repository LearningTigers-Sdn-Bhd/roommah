import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { CreatePropertyDialog } from '@/features/admin/create-property-dialog';
import { index, show } from '@/routes/admin/properties';

type Option = { value: string; label: string };
type Row = {
    id: number;
    code: string;
    name: string;
    type: string | null;
    status: string;
    city: string | null;
    country_code: string | null;
    created_at: string;
};
type Paginator = {
    data: Row[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
type Props = {
    properties: Paginator;
    filters: {
        search: string | null;
        status: string | null;
        type: string | null;
        sort: string | null;
    };
    statuses: Option[];
    types: Option[];
};

const statusTone = (status: string) =>
    status === 'live'
        ? 'success'
        : status === 'suspended'
          ? 'danger'
          : status === 'pending_approval'
            ? 'warning'
            : 'neutral';

export default function PropertiesIndex({
    properties,
    filters,
    statuses,
    types,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [type, setType] = useState(filters.type ?? '');
    const [sort, setSort] = useState(filters.sort ?? '');

    function apply(next: Partial<Record<string, string>>) {
        const merged = {
            search,
            status,
            type,
            sort,
            ...next,
        };
        const query = Object.fromEntries(
            Object.entries(merged).filter(([, v]) => v !== ''),
        );
        router.get(index.url({ query }), {}, { preserveState: true });
    }

    return (
        <main className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Properties" />
            <PageHeader
                title="Properties"
                description="Directory of all onboarded, live and suspended properties."
                actions={
                    !locked ? <CreatePropertyDialog types={types} /> : null
                }
            />
            <form
                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    apply({ search });
                }}
            >
                <Input
                    type="search"
                    aria-label="Search properties"
                    placeholder="Name, code or city"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <select
                    aria-label="Filter by status"
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                    value={status}
                    onChange={(e) => {
                        setStatus(e.target.value);
                        apply({ status: e.target.value });
                    }}
                >
                    <option value="">All statuses</option>
                    {statuses.map((s) => (
                        <option key={s.value} value={s.value}>
                            {s.label}
                        </option>
                    ))}
                </select>
                <select
                    aria-label="Filter by type"
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                    value={type}
                    onChange={(e) => {
                        setType(e.target.value);
                        apply({ type: e.target.value });
                    }}
                >
                    <option value="">All types</option>
                    {types.map((t) => (
                        <option key={t.value} value={t.value}>
                            {t.label}
                        </option>
                    ))}
                </select>
                <select
                    aria-label="Sort properties"
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                    value={sort}
                    onChange={(e) => {
                        setSort(e.target.value);
                        apply({ sort: e.target.value });
                    }}
                >
                    <option value="">Newest first</option>
                    <option value="name">Name (A–Z)</option>
                    <option value="-name">Name (Z–A)</option>
                    <option value="code">Code (A–Z)</option>
                    <option value="-code">Code (Z–A)</option>
                </select>
                <div className="flex gap-2">
                    <Button
                        type="submit"
                        variant="secondary"
                        className="flex-1"
                    >
                        Filter
                    </Button>
                    {(filters.search ||
                        filters.status ||
                        filters.type ||
                        filters.sort) && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                setStatus('');
                                setType('');
                                setSort('');
                                router.get(index.url());
                            }}
                        >
                            Clear
                        </Button>
                    )}
                </div>
            </form>
            {!properties.data.length ? (
                <EmptyState
                    title="No properties found"
                    description="Adjust your filters or create a new property."
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Code</th>
                                <th className="px-4 py-3">Property</th>
                                <th className="px-4 py-3">Type</th>
                                <th className="px-4 py-3">Location</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Created</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {properties.data.map((p) => (
                                <tr key={p.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-mono text-xs">
                                        <Link
                                            href={show(p.code)}
                                            className="font-semibold underline"
                                        >
                                            {p.code}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 font-medium">
                                        <Link
                                            href={show(p.code)}
                                            className="hover:underline"
                                        >
                                            {p.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 capitalize">
                                        {p.type?.replaceAll('_', ' ') ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {[p.city, p.country_code]
                                            .filter(Boolean)
                                            .join(', ') || '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge
                                            tone={statusTone(p.status)}
                                        >
                                            {p.status.replaceAll('_', ' ')}
                                        </StatusBadge>
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {p.created_at ? (
                                            <DateText value={p.created_at} />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <nav
                aria-label="Property directory pagination"
                className="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                {properties.prev_page_url ? (
                    <Link className="underline" href={properties.prev_page_url}>
                        Previous
                    </Link>
                ) : (
                    <span />
                )}
                <span className="text-muted-foreground">
                    Page {properties.current_page} of {properties.last_page} ·{' '}
                    {properties.total} properties
                </span>
                {properties.next_page_url ? (
                    <Link className="underline" href={properties.next_page_url}>
                        Next
                    </Link>
                ) : (
                    <span />
                )}
            </nav>
        </main>
    );
}
