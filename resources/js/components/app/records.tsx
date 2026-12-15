import type { ColumnDef } from '@tanstack/react-table';
import type { ReactNode } from 'react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
export function Records<T>({
    title,
    rows,
    identify,
    columns,
    empty,
}: {
    title: string;
    rows: T[];
    identify?: (row: T) => string | number;
    columns: Record<string, (row: T) => ReactNode>;
    empty?: string;
}) {
    return (
        <DataTable
            label={title}
            data={rows}
            getRowId={(row, index) => String(identify ? identify(row) : index)}
            columns={Object.entries(columns).map<ColumnDef<T>>(
                ([header, render]) => ({
                    header,
                    cell: ({ row }) => render(row.original),
                }),
            )}
            empty={
                <EmptyState
                    title={'No ' + title.toLowerCase()}
                    description={empty}
                />
            }
        />
    );
}
