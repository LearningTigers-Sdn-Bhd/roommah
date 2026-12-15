import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
export type Pagination = {
    current_page: number;
    last_page: number;
    total: number;
};
export function PageLinks({
    pagination: { current_page: page, last_page: last, total },
    href,
}: {
    pagination: Pagination;
    href: (page: number) => string;
}) {
    return (
        <nav
            aria-label="Pagination"
            className="flex flex-wrap items-center justify-end gap-3 text-sm print:hidden"
        >
            <span className="mr-auto text-muted-foreground">
                {total} results · Page {page} of {last}
            </span>
            {page > 1 && (
                <Button variant="outline" size="sm" asChild>
                    <Link preserveScroll href={href(Math.min(last, page - 1))}>
                        Previous
                    </Link>
                </Button>
            )}
            {page < last && (
                <Button variant="outline" size="sm" asChild>
                    <Link preserveScroll href={href(page + 1)}>
                        Next
                    </Link>
                </Button>
            )}
        </nav>
    );
}
