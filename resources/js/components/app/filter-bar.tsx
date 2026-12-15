import { Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export function FilterBar({
    search,
    onSearch,
    label = 'Search',
    children,
}: {
    search: string;
    onSearch: (search: string) => void;
    label?: string;
    children?: ReactNode;
}) {
    return (
        <form
            role="search"
            className="flex flex-wrap items-center gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                const value = new FormData(event.currentTarget).get('search');
                if (typeof value === 'string') onSearch(value.trim());
            }}
        >
            <Input
                key={search}
                type="search"
                name="search"
                defaultValue={search}
                placeholder={label}
                aria-label={label}
                className="min-w-40 flex-1 sm:max-w-xs"
            />
            {children}
            <Button type="submit" variant="outline">
                <Search />
                Search
            </Button>
        </form>
    );
}
