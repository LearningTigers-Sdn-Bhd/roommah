import { HttpResponseError } from '@inertiajs/core';
import { http, router } from '@inertiajs/react';
import {
    ArrowUpRight,
    Building2,
    CalendarDays,
    CornerDownLeft,
    FileText,
    LoaderCircle,
    Search,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types/navigation';

type SearchProps = {
    items: NavItem[];
    recordSearch?: (query: string) => { method: 'get'; url: string };
};

type Hit = {
    kind: 'property' | 'reservation';
    label: string;
    propertyCode: string;
    propertyName: string;
    url: string;
};

function useRecords(query: string, recordSearch: SearchProps['recordSearch']) {
    const [result, setResult] = useState<{
        query: string;
        hits: Hit[];
        error?: string;
    }>();
    useEffect(() => {
        if (!recordSearch || query.length < 2) return;
        const controller = new AbortController();
        const { signal } = controller;
        const timer = window.setTimeout(async () => {
            try {
                const response = await http.getClient().request({
                    ...recordSearch(query),
                    headers: { Accept: 'application/json' },
                    signal,
                });
                if (!signal.aborted)
                    setResult({ query, hits: JSON.parse(response.data).hits });
            } catch (e) {
                if (signal.aborted) return;
                const response =
                    e instanceof HttpResponseError ? e.response : null;
                const message = response?.headers['content-type']?.includes(
                    'application/json',
                )
                    ? JSON.parse(response.data).message
                    : 'Search unavailable. Check your connection and try again.';
                setResult({ query, hits: [], error: message });
            }
        }, 300);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, recordSearch]);
    return recordSearch && result?.query === query ? result : undefined;
}

export function AppSearch({ items, recordSearch }: SearchProps) {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        function onKeyDown(event: KeyboardEvent) {
            if (
                !(event.metaKey || event.ctrlKey) ||
                event.key.toLowerCase() !== 'k' ||
                event.altKey ||
                event.shiftKey ||
                event.defaultPrevented ||
                event.isComposing
            )
                return;
            if (
                !open &&
                document.querySelector(
                    '[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]',
                )
            )
                return;
            event.preventDefault();
            if (!event.repeat) setOpen(!open);
        }
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open]);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    aria-label={
                        recordSearch ? 'Search platform' : 'Search pages'
                    }
                    aria-keyshortcuts="Meta+K Control+K"
                    className="h-10 rounded-xl font-normal text-muted-foreground not-first:max-2xl:size-10 not-first:max-2xl:justify-center max-sm:size-10 sm:w-[clamp(12rem,22vw,20rem)] sm:justify-start not-first:max-2xl:[&>kbd]:hidden not-first:max-2xl:[&>span]:hidden"
                >
                    <Search />
                    <span className="hidden sm:inline">Search…</span>
                    <kbd className="ml-auto hidden items-center gap-1 rounded-md border bg-muted px-1.5 py-0.5 font-sans text-xs sm:flex">
                        ⌘ K <span className="opacity-50">/</span> Ctrl K
                    </kbd>
                </Button>
            </DialogTrigger>
            <DialogContent className="top-[min(12dvh,7rem)] translate-y-0 gap-0 overflow-hidden rounded-2xl p-0 shadow-2xl sm:max-w-xl [&>button]:top-3 [&>button]:right-3 [&>button]:rounded-lg [&>button]:p-2 [&>button]:hover:bg-muted">
                <DialogTitle className="sr-only">Search</DialogTitle>
                <DialogDescription className="sr-only">
                    {recordSearch
                        ? 'Search pages, properties by name or code, or reservations by exact reference.'
                        : 'Search pages in your current menu.'}
                </DialogDescription>
                <SearchPalette
                    items={items}
                    recordSearch={recordSearch}
                    close={() => setOpen(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function SearchPalette({
    items,
    recordSearch,
    close,
}: SearchProps & { close: () => void }) {
    const [input, setInput] = useState('');
    const query = input.trim();
    const term = query.toLowerCase();
    const pages = items.filter(({ title, group }) =>
        `${title} ${group ?? ''}`.toLowerCase().includes(term),
    );
    const records = useRecords(query, recordSearch);
    const loading = recordSearch && query.length >= 2 && !records;

    function visit(url: string, external = false) {
        close();
        if (external) window.open(url, '_blank', 'noopener,noreferrer');
        else router.visit(url);
    }

    return (
        <Command
            label="Search"
            loop
            shouldFilter={false}
            className="rounded-none **:data-[slot=command-input-wrapper]:h-14 **:data-[slot=command-input-wrapper]:px-5 **:data-[slot=command-input-wrapper]:pr-14 [&_[cmdk-item]]:cursor-pointer [&_[cmdk-item]]:gap-3 [&_[cmdk-item]]:rounded-xl [&_[cmdk-item]]:p-2.5 [&_[cmdk-item][data-selected=true]]:bg-primary/10"
        >
            <CommandInput
                value={input}
                onValueChange={setInput}
                maxLength={100}
                placeholder={
                    recordSearch
                        ? 'Search pages, properties or references…'
                        : 'Search pages…'
                }
                className="min-w-0 text-base sm:text-sm"
            />
            <CommandList className="max-h-[min(54dvh,23rem)] scroll-py-2 p-1.5">
                {pages.length > 0 && (
                    <CommandGroup heading="Pages">
                        {pages.map((page) => {
                            const Icon = page.icon ?? FileText;
                            return (
                                <CommandItem
                                    key={page.title}
                                    value={page.title}
                                    onSelect={() =>
                                        visit(toUrl(page.href), page.external)
                                    }
                                    className="group"
                                >
                                    <span className="grid size-8 shrink-0 place-items-center rounded-lg border bg-background group-data-[selected=true]:border-primary/20">
                                        <Icon className="text-primary" />
                                    </span>
                                    <span className="font-medium">
                                        {page.title}
                                    </span>
                                    <span className="ml-auto text-xs text-muted-foreground">
                                        {page.group}
                                    </span>
                                    {page.external ? (
                                        <ArrowUpRight aria-label="Opens in a new tab" />
                                    ) : (
                                        <CornerDownLeft className="invisible group-data-[selected=true]:visible" />
                                    )}
                                </CommandItem>
                            );
                        })}
                    </CommandGroup>
                )}
                {records && records.hits.length > 0 && (
                    <CommandGroup heading="Records">
                        {records.hits.map((hit) => (
                            <CommandItem
                                key={`${hit.url}:${hit.label}`}
                                value={`${hit.url}:${hit.label}`}
                                onSelect={() => visit(hit.url)}
                            >
                                {hit.kind === 'property' ? (
                                    <Building2 />
                                ) : (
                                    <CalendarDays />
                                )}
                                <div className="min-w-0">
                                    <p className="truncate font-medium">
                                        {hit.label}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {hit.kind === 'reservation'
                                            ? `Support access at ${hit.propertyName}`
                                            : 'Property'}{' '}
                                        · {hit.propertyCode}
                                    </p>
                                </div>
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}
                <div
                    role="status"
                    className="flex items-center gap-2 px-3 py-3 text-sm text-muted-foreground empty:hidden"
                >
                    {!recordSearch ? (
                        pages.length === 0 &&
                        'No matching pages. Try another name.'
                    ) : loading ? (
                        <>
                            <LoaderCircle className="size-4 animate-spin" />{' '}
                            Searching records…
                        </>
                    ) : records?.error ? (
                        <span className="text-destructive">
                            {records.error}
                        </span>
                    ) : query.length < 2 ? (
                        'Type at least 2 characters to search records.'
                    ) : !pages.length && !records?.hits.length ? (
                        'No matches. Try a property name, code or exact reservation reference.'
                    ) : null}
                </div>
            </CommandList>
            <div className="hidden gap-4 border-t bg-muted/40 px-5 py-3 text-xs text-muted-foreground sm:flex [&_kbd]:mr-1 [&_kbd]:rounded [&_kbd]:border [&_kbd]:bg-background [&_kbd]:px-1.5 [&_kbd]:py-0.5 [&_kbd]:text-foreground">
                <span>
                    <kbd>↑ ↓</kbd> Navigate
                </span>
                <span>
                    <kbd>Enter</kbd> Open
                </span>
                <span className="ml-auto">
                    <kbd>Esc</kbd> Close
                </span>
            </div>
        </Command>
    );
}
