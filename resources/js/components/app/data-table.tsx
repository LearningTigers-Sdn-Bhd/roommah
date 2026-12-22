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
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { QueryParams, RouteDefinition } from '@/wayfinder';

type Server = {
    route: (options: { mergeQuery: QueryParams }) => RouteDefinition<'get'>;
    only?: string[];
    paginationSummary?: ReactNode;
    sort?: string;
    search?: string;
    searchKey?: string;
    /** Searches while typing, with no button. */
    liveSearch?: boolean;
    /** Filters that sit on the search row. */
    filters?: ReactNode;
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
    /** Total rows under the body. */
    footer?: ReactNode;
};

function pageNumbers(current: number, last: number) {
    if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1);
    if (current <= 4) return [1, 2, 3, 4, 5, 'end', last];
    if (current >= last - 3)
        return [1, 'start', last - 4, last - 3, last - 2, last - 1, last];
    return [1, 'start', current - 1, current, current + 1, 'end', last];
}

export function DataTable<T>({
    columns,
    data,
    getRowId,
    label,
    empty,
    server,
    footer,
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
            only: server.only ?? [],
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
                    live={server.liveSearch}
                    label={'Search ' + label}
                    onSearch={(value) =>
                        visit({ [server.searchKey ?? 'search']: value || null })
                    }
                >
                    {server.filters}
                </FilterBar>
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
                                            className="px-4 text-sm font-medium text-foreground"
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
                    {footer && data.length > 0 && (
                        <TableFooter>{footer}</TableFooter>
                    )}
                </Table>
                {pagination &&
                    (pagination.last_page > 1 || server?.paginationSummary) && (
                        <Pagination className="@container flex-wrap items-center justify-end gap-x-4 gap-y-2 border-t px-3 py-2 text-sm">
                            {server?.paginationSummary}
                            <PaginationContent className="w-full justify-end @2xl:w-auto">
                                <PaginationItem>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="@2xl:size-8 @2xl:p-0"
                                        aria-label="Previous page"
                                        disabled={pagination.current_page <= 1}
                                        onClick={() =>
                                            visit({
                                                page:
                                                    pagination.current_page - 1,
                                            })
                                        }
                                    >
                                        <ChevronLeft />
                                        <span className="@2xl:hidden">
                                            Previous
                                        </span>
                                    </Button>
                                </PaginationItem>
                                <PaginationItem
                                    className="px-2 text-xs tabular-nums @2xl:hidden"
                                    aria-live="polite"
                                >
                                    {pagination.current_page} of{' '}
                                    {pagination.last_page}
                                </PaginationItem>
                                {pageNumbers(
                                    pagination.current_page,
                                    pagination.last_page,
                                ).map((page) => (
                                    <PaginationItem
                                        key={page}
                                        className="hidden @2xl:block"
                                    >
                                        {typeof page === 'number' ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="min-w-8 px-2 tabular-nums"
                                                variant={
                                                    page ===
                                                    pagination.current_page
                                                        ? 'default'
                                                        : 'ghost'
                                                }
                                                aria-label={`Page ${page}`}
                                                aria-current={
                                                    page ===
                                                    pagination.current_page
                                                        ? 'page'
                                                        : undefined
                                                }
                                                onClick={() => {
                                                    if (
                                                        page !==
                                                        pagination.current_page
                                                    )
                                                        visit({ page });
                                                }}
                                            >
                                                {page}
                                            </Button>
                                        ) : (
                                            <span
                                                aria-hidden="true"
                                                className="px-1 text-muted-foreground"
                                            >
                                                …
                                            </span>
                                        )}
                                    </PaginationItem>
                                ))}
                                <PaginationItem>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="@2xl:size-8 @2xl:p-0"
                                        aria-label="Next page"
                                        disabled={
                                            pagination.current_page >=
                                            pagination.last_page
                                        }
                                        onClick={() =>
                                            visit({
                                                page:
                                                    pagination.current_page + 1,
                                            })
                                        }
                                    >
                                        <span className="@2xl:hidden">
                                            Next
                                        </span>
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
