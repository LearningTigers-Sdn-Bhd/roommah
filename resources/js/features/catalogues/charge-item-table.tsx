import type { ColumnDef } from '@tanstack/react-table';
import { Archive, ArrowDown, ArrowUp, Pencil } from 'lucide-react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import type { ChargeItemRecord } from '@/features/catalogues/types';

type Props = {
    items: ChargeItemRecord[];
    currency: string;
    currencyDecimals: number;
    editable: boolean;
    onEdit: (item: ChargeItemRecord) => void;
    onArchive: (item: ChargeItemRecord) => void;
    onMove: (index: number, direction: -1 | 1) => void;
};

export function ChargeItemTable({
    items,
    currency,
    currencyDecimals,
    editable,
    onEdit,
    onArchive,
    onMove,
}: Props) {
    const columns: ColumnDef<ChargeItemRecord>[] = [
        {
            accessorKey: 'name',
            header: 'Item',
            cell: ({ row: { original: item } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{item.name}</p>
                    <p className="font-mono text-xs text-muted-foreground">
                        {item.code} · {item.category_label}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'default_amount',
            header: 'Default price',
            cell: ({ row: { original: item } }) => (
                <div className="space-y-0.5 tabular-nums">
                    {item.default_amount !== null ? (
                        <MoneyText
                            amount={item.default_amount}
                            currency={currency}
                            decimals={currencyDecimals}
                        />
                    ) : (
                        <span className="text-muted-foreground">
                            Priced on posting
                        </span>
                    )}
                    <p className="text-xs text-muted-foreground">
                        {item.charging_unit_label}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'active',
            header: 'Status',
            cell: ({ row: { original: item } }) => (
                <div className="flex flex-wrap gap-1">
                    {item.active ? (
                        <StatusBadge tone="success">Active</StatusBadge>
                    ) : (
                        <StatusBadge>Archived</StatusBadge>
                    )}
                    {item.needs_child_price_review && (
                        <StatusBadge tone="warning">
                            Review child prices
                        </StatusBadge>
                    )}
                </div>
            ),
        },
    ];

    if (editable) {
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row }) => {
                const item = row.original;
                return (
                    <div className="flex flex-wrap justify-end gap-1">
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === 0}
                            aria-label={`Move ${item.name} up`}
                            onClick={() => onMove(row.index, -1)}
                        >
                            <ArrowUp className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === items.length - 1}
                            aria-label={`Move ${item.name} down`}
                            onClick={() => onMove(row.index, 1)}
                        >
                            <ArrowDown className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => onEdit(item)}
                        >
                            <Pencil />
                            Edit
                        </Button>
                        {item.active && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => onArchive(item)}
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
            label="Charge items"
            data={items}
            columns={columns}
            getRowId={(row) => String(row.id)}
            empty={
                <EmptyState
                    title="No charge items yet"
                    description={
                        editable
                            ? 'Add a charge item to post extras and services to guest folios.'
                            : undefined
                    }
                />
            }
        />
    );
}
