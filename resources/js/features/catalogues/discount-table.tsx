import type { ColumnDef } from '@tanstack/react-table';
import { Archive, ArrowDown, ArrowUp, Pencil } from 'lucide-react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import type { DiscountRecord } from '@/features/catalogues/types';

type Props = {
    discounts: DiscountRecord[];
    currency: string;
    currencyDecimals: number;
    editable: boolean;
    onEdit: (discount: DiscountRecord) => void;
    onArchive: (discount: DiscountRecord) => void;
    onMove: (index: number, direction: -1 | 1) => void;
};

export function DiscountTable({
    discounts,
    currency,
    currencyDecimals,
    editable,
    onEdit,
    onArchive,
    onMove,
}: Props) {
    const columns: ColumnDef<DiscountRecord>[] = [
        {
            accessorKey: 'name',
            header: 'Discount',
            cell: ({ row: { original: d } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{d.name}</p>
                    <p className="font-mono text-xs text-muted-foreground">
                        {d.code}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'value',
            header: 'Value',
            cell: ({ row: { original: d } }) => (
                <div className="tabular-nums">
                    {d.type === 'percent' ? (
                        `${d.value ?? '0'}%`
                    ) : d.value ? (
                        <MoneyText
                            amount={d.value}
                            currency={currency}
                            decimals={currencyDecimals}
                        />
                    ) : (
                        '—'
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'scope_label',
            header: 'Applies to',
            cell: ({ row: { original: d } }) => (
                <div className="max-w-64 space-y-0.5 whitespace-normal">
                    <p>{d.scope_label}</p>
                    {d.selected_transaction_codes.length > 0 && (
                        <p className="text-xs text-muted-foreground">
                            {d.selected_transaction_codes.join(', ')}
                        </p>
                    )}
                </div>
            ),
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

    if (editable) {
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row }) => {
                const d = row.original;
                return (
                    <div className="flex flex-wrap justify-end gap-1">
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === 0}
                            aria-label={`Move ${d.name} up`}
                            onClick={() => onMove(row.index, -1)}
                        >
                            <ArrowUp className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === discounts.length - 1}
                            aria-label={`Move ${d.name} down`}
                            onClick={() => onMove(row.index, 1)}
                        >
                            <ArrowDown className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => onEdit(d)}
                        >
                            <Pencil />
                            Edit
                        </Button>
                        {d.active && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => onArchive(d)}
                            >
                                <Archive />
                                Archive
                            </Button>
                        )}
                    </div>
                );
            },
        });
    }

    return (
        <DataTable
            label="Discounts"
            data={discounts}
            columns={columns}
            getRowId={(row) => String(row.id)}
            empty={
                <EmptyState
                    title="No discounts yet"
                    description={
                        editable
                            ? 'Add a discount to apply percentage or fixed reductions on folios.'
                            : undefined
                    }
                />
            }
        />
    );
}
