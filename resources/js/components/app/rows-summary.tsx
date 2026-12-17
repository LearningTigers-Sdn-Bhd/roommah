import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type RowsPagination = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

/** Keeps a chosen page size in the next URL. */
export const sizeQuery = (perPage: number, fallback = 25) =>
    perPage === fallback ? {} : { per_page: perPage };

/** Row count and rows-per-page choice for a DataTable footer. */
export function RowsSummary({
    pagination,
    noun: [one, many],
    onSizeChange,
}: {
    pagination: RowsPagination;
    noun: [string, string];
    onSizeChange: (size: number) => void;
}) {
    return (
        <>
            <span
                aria-live="polite"
                className="mr-auto text-muted-foreground tabular-nums"
            >
                {pagination.last_page > 1 &&
                    `${pagination.from}–${pagination.to} of `}
                {pagination.total} {pagination.total === 1 ? one : many}
            </span>
            <Select
                value={String(pagination.per_page)}
                onValueChange={(value) => onSizeChange(Number(value))}
            >
                <SelectTrigger aria-label="Rows per page" size="sm">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {[10, 25, 50, 100].map((size) => (
                        <SelectItem key={size} value={String(size)}>
                            {size} per page
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </>
    );
}
