import type { ColumnDef } from '@tanstack/react-table';
import { Archive, Pencil } from 'lucide-react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import type { TaxPageProps } from '@/pages/catalogues/taxes';

type Tax = App.Data.Catalogues.TaxData;
export function TaxTable({
    taxes,
    currency,
    currencyDecimals,
    onEdit,
    onArchive,
    editable,
}: Pick<TaxPageProps, 'taxes' | 'currency' | 'currencyDecimals'> & {
    onEdit: (tax: Tax) => void;
    onArchive: (tax: Tax) => void;
    editable: boolean;
}) {
    const columns: ColumnDef<Tax>[] = [
        {
            accessorKey: 'name',
            header: 'Tax',
            cell: ({ row: { original: tax } }) => (
                <div className="max-w-56 space-y-1 wrap-anywhere whitespace-normal">
                    <p className="font-medium">{tax.name}</p>
                    <p className="font-mono text-xs text-muted-foreground">
                        {tax.code}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'rate',
            header: 'Rate',
            cell: ({ row: { original: tax } }) => (
                <div className="space-y-1 tabular-nums">
                    {tax.rate_type === 'percent' ? (
                        tax.rate + '%'
                    ) : (
                        <MoneyText
                            amount={tax.rate}
                            currency={currency}
                            decimals={currencyDecimals}
                        />
                    )}
                    {tax.bed_rate !== null && (
                        <p className="text-xs text-muted-foreground">
                            Bed:{' '}
                            <MoneyText
                                amount={tax.bed_rate}
                                currency={currency}
                                decimals={currencyDecimals}
                            />
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        {tax.is_inclusive ? 'Inclusive' : 'Exclusive'}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'applies_to',
            header: 'Applies to',
            cell: ({ row: { original: tax } }) => (
                <div className="max-w-64 space-y-1 wrap-anywhere whitespace-normal">
                    <span className="text-xs text-muted-foreground lg:hidden">
                        Applies to
                    </span>
                    <p>{tax.applies_to.join(', ') || 'Not assigned'}</p>
                    {tax.foreign_guests_only && (
                        <p className="text-xs text-muted-foreground">
                            Foreign guests only
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'posting_code',
            header: 'Posting code',
            cell: ({ row }) => (
                <span className="block font-mono text-xs wrap-anywhere whitespace-normal">
                    <span className="mb-1 block font-sans text-muted-foreground lg:hidden">
                        Posting code
                    </span>
                    {row.original.posting_code}
                </span>
            ),
        },
        {
            accessorKey: 'enabled',
            header: 'Status',
            cell: ({ row }) =>
                row.original.enabled ? (
                    <StatusBadge tone="success">Active</StatusBadge>
                ) : (
                    <StatusBadge>Archived</StatusBadge>
                ),
        },
    ];
    if (editable) {
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: tax } }) => (
                <div className="flex flex-wrap justify-end gap-1">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        aria-label={'Edit ' + tax.name}
                        onClick={() => onEdit(tax)}
                    >
                        <Pencil />
                        Edit
                    </Button>
                    {tax.enabled && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            aria-label={'Archive ' + tax.name}
                            onClick={() => onArchive(tax)}
                        >
                            <Archive />
                            Archive
                        </Button>
                    )}
                </div>
            ),
        });
    }
    return (
        <div className="max-lg:[&_tbody_tr]:grid max-lg:[&_tbody_tr]:grid-cols-2 max-lg:[&_tbody_tr]:items-center max-lg:[&_tbody_tr]:py-2 max-lg:[&_td]:min-w-0 max-lg:[&_td]:py-2 max-lg:[&_td[colspan]]:col-span-2 max-lg:[&_thead]:sr-only">
            <DataTable
                label="Taxes"
                data={taxes}
                columns={columns}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        title="No taxes yet"
                        description={
                            editable
                                ? 'Add a tax to set up its rate and collection rules.'
                                : undefined
                        }
                    />
                }
            />
        </div>
    );
}
