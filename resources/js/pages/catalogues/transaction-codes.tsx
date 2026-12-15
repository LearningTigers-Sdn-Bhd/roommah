import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useMemo, useState } from 'react';
import { CatalogueNav } from '@/components/app/catalogue-nav';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Input } from '@/components/ui/input';
import type { TransactionCodeRecord } from '@/features/catalogues/types';

type Props = {
    codes: TransactionCodeRecord[];
};

export default function TransactionCodes({ codes }: Props) {
    const [search, setSearch] = useState('');

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return codes;
        return codes.filter(
            (c) =>
                c.code.toLowerCase().includes(q) ||
                c.name.toLowerCase().includes(q) ||
                c.category_label.toLowerCase().includes(q) ||
                c.kind_label.toLowerCase().includes(q),
        );
    }, [codes, search]);

    const columns: ColumnDef<TransactionCodeRecord>[] = [
        {
            accessorKey: 'code',
            header: 'Code',
            cell: ({ row: { original: c } }) => (
                <div className="space-y-0.5">
                    <p className="font-mono text-sm font-medium">{c.code}</p>
                    {c.is_system && (
                        <StatusBadge tone="neutral">System</StatusBadge>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'name',
            header: 'Name',
            cell: ({ row: { original: c } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{c.name}</p>
                    <p className="text-xs text-muted-foreground">
                        {c.kind_label} · {c.category_label}
                    </p>
                </div>
            ),
        },
        {
            id: 'history',
            header: 'Latest change',
            cell: ({ row: { original: c } }) => {
                const latest = c.versions[0];
                if (!latest)
                    return <span className="text-muted-foreground">—</span>;
                return (
                    <div className="text-xs text-muted-foreground">
                        <DateText value={latest.effective_from} />
                        {latest.changed_by_name && (
                            <span> · {latest.changed_by_name}</span>
                        )}
                        {c.versions.length > 1 && (
                            <p>{c.versions.length} versions</p>
                        )}
                    </div>
                );
            },
        },
        {
            accessorKey: 'active',
            header: 'Status',
            cell: ({ row }) =>
                row.original.active ? (
                    <StatusBadge tone="success">Active</StatusBadge>
                ) : (
                    <StatusBadge>Archived</StatusBadge>
                ),
        },
    ];

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Transaction codes" />
            <CatalogueNav />
            <PageHeader
                title="Transaction codes"
                description="All posting codes for charges, taxes, discounts and payments on this property."
            />
            <div className="max-w-sm">
                <Input
                    aria-label="Search transaction codes"
                    type="search"
                    placeholder="Filter by code, name or category..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            </div>
            <DataTable
                label="Transaction codes"
                data={filtered}
                columns={columns}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        title="No matching transaction codes"
                        description="Try a different search term."
                    />
                }
            />
        </div>
    );
}
