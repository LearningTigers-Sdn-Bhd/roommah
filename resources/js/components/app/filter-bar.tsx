import { Search } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export function FilterBar({
    search,
    onSearch,
    label = 'Search',
    live = false,
    children,
}: {
    search: string;
    onSearch: (search: string) => void;
    label?: string;
    /** Searches while typing, with no button. Leave off when the filters apply on submit. */
    live?: boolean;
    children?: ReactNode;
}) {
    const [draft, setDraft] = useState(search);
    /** The last value sent, so the page echoing it back does not overwrite newer typing. */
    const sent = useRef(search);
    const latest = useRef(onSearch);
    latest.current = onSearch;

    useEffect(() => {
        if (search !== sent.current) {
            sent.current = search;
            setDraft(search);
        }
    }, [search]);

    useEffect(() => {
        const value = draft.trim();
        if (!live || value === sent.current) return;
        const timeout = setTimeout(() => {
            sent.current = value;
            latest.current(value);
        }, 300);
        return () => clearTimeout(timeout);
    }, [draft, live]);

    return (
        <form
            role="search"
            className="flex flex-wrap items-center gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                const value = draft.trim();
                sent.current = value;
                onSearch(value);
            }}
        >
            <div
                className={cn(
                    'relative min-w-56 flex-1',
                    !live && 'sm:max-w-xs',
                )}
            >
                {live && (
                    <Search
                        aria-hidden
                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                )}
                <Input
                    type="search"
                    name="search"
                    value={draft}
                    onChange={(event) => setDraft(event.target.value)}
                    placeholder={label}
                    aria-label={label}
                    className={cn(live && 'pl-9')}
                />
            </div>
            {children}
            {!live && (
                <Button type="submit" variant="outline">
                    <Search />
                    Search
                </Button>
            )}
        </form>
    );
}
