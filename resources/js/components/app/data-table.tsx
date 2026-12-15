import { router } from '@inertiajs/react';
import {
    flexRender,
    getCoreRowModel,
    useReactTable,
} from '@tanstack/react-table';
import type { ColumnDef } from '@tanstack/react-table';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { FilterBar } from '@/components/app/filter-bar';
import { Button } from '@/components/ui/button';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
} from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { QueryParams, RouteDefinition } from '@/wayfinder';

type Server = {
    route: (options: { mergeQuery: QueryParams }) => RouteDefinition<'get'>;
    sort?: string;
    search?: string;
    searchKey?: string;
    pagination?: Pick<
        Illuminate.LengthAwarePaginator<number, unknown>['meta'],
        'current_page' | 'last_page'
    >;
};

type Props<T> = {
    columns: ColumnDef<T>[];
    data: T[];
    getRowId: (row: T, index: number) => string;
    label: string;
    empty?: ReactNode;
    server?: Server;
};

export function DataTable<T>({
    columns,
    data,
    getRowId,
    label,
    empty,
    server,
}: Props<T>) {
    'use no memo'; // TanStack exposes a stable table whose row model changes between visits.
    const table = useReactTable({
        columns,
        data,
        getRowId,
        getCoreRowModel: getCoreRowModel(),
        manualSorting: true,
        manualPagination: true,
        manualFiltering: true,
    });
    const sort = server?.sort;
    const pagination = server?.pagination;
    function visit(params: QueryParams) {
        if (!server) return;
        router.visit(server.route({ mergeQuery: { page: 1, ...params } }), {
            preserveState: true,
            preserveScroll: true,
        });
    }
    return (
        // min-w-0 lets the table scroll sideways inside a grid page instead of being cut off.
        <div className="min-w-0 space-y-4">
            {server?.search !== undefined && (
                <FilterBar
                    search={server.search}
                    label={'Search ' + label}
                    onSearch={(value) =>
                        visit({ [server.searchKey ?? 'search']: value || null })
                    }
                />
            )}
            <div className="overflow-hidden rounded-xl border bg-card shadow-xs">
                <Table aria-label={label}>
                    <TableHeader className="bg-muted/50">
                        {table.getHeaderGroups().map((group) => (
                            <TableRow key={group.id}>
                                {group.headers.map((header) => {
                                    const { column } = header;
                                    const sortable =
                                        server &&
                                        column.columnDef.enableSorting;
                                    const asc = sort === column.id;
                                    const desc = sort === '-' + column.id;
                                    const Icon = asc
                                        ? ArrowUp
                                        : desc
                                          ? ArrowDown
                                          : ArrowUpDown;
                                    const title = header.isPlaceholder
                                        ? null
                                        : flexRender(
                                              column.columnDef.header,
                                              header.getContext(),
                                          );
                                    return (
                                        <TableHead
                                            key={header.id}
                                            colSpan={header.colSpan}
                                            className="px-4 text-xs font-semibold text-muted-foreground"
                                            aria-sort={
                                                sortable
                                                    ? asc
                                                        ? 'ascending'
                                                        : desc
                                                          ? 'descending'
                                                          : 'none'
                                                    : undefined
                                            }
                                        >
                                            {sortable ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="-ml-3"
                                                    onClick={() =>
                                                        visit({
                                                            sort: asc
                                                                ? '-' +
                                                                  column.id
                                                                : column.id,
                                                        })
                                                    }
                                                >
                                                    {title}
                                                    <Icon />
                                                </Button>
                                            ) : (
                                                title
                                            )}
                                        </TableHead>
                                    );
                                })}
                            </TableRow>
                        ))}
                    </TableHeader>
                    <TableBody>
                        {table.getRowModel().rows.map((row) => (
                            <TableRow key={row.id}>
                                {row.getVisibleCells().map((cell) => (
                                    <TableCell
                                        key={cell.id}
                                        className="px-4 py-3"
                                    >
                                        {flexRender(
                                            cell.column.columnDef.cell,
                                            cell.getContext(),
                                        )}
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                        {!data.length && (
                            <TableRow>
                                <TableCell colSpan={columns.length}>
                                    {empty ?? <EmptyState title="No results" />}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
                {pagination && pagination.last_page > 1 && (
                    <Pagination className="justify-end border-t p-3">
                        <PaginationContent>
                            <PaginationItem>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="outline"
                                    aria-label="Previous page"
                                    disabled={pagination.current_page <= 1}
                                    onClick={() =>
                                        visit({
                                            page: pagination.current_page - 1,
                                        })
                                    }
                                >
                                    <ChevronLeft />
                                </Button>
                            </PaginationItem>
                            <PaginationItem
                                className="px-2 text-sm tabular-nums"
                                aria-live="polite"
                            >
                                Page {pagination.current_page} of{' '}
                                {pagination.last_page}
                            </PaginationItem>
                            <PaginationItem>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="outline"
                                    aria-label="Next page"
                                    disabled={
                                        pagination.current_page >=
                                        pagination.last_page
                                    }
                                    onClick={() =>
                                        visit({
                                            page: pagination.current_page + 1,
                                        })
                                    }
                                >
                                    <ChevronRight />
                                </Button>
                            </PaginationItem>
                        </PaginationContent>
                    </Pagination>
                )}
            </div>
        </div>
    );
}
