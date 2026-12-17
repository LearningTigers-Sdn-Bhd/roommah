import { LoaderCircle, RotateCcw, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export function DirectoryToolbar({
    search,
    label,
    placeholder,
    maxLength,
    busy,
    filtered,
    total,
    onSearch,
    onSubmit,
    onReset,
    className,
    children,
}: {
    search: string;
    label: string;
    placeholder: string;
    maxLength: number;
    busy: boolean;
    filtered: boolean;
    total: number;
    onSearch: (value: string) => void;
    onSubmit: () => void;
    onReset: () => void;
    className?: string;
    children: ReactNode;
}) {
    return (
        <form
            role="search"
            className={cn(
                'grid grid-cols-2 items-center gap-2 @2xl:grid-cols-[minmax(0,1fr)_22%_22%] @2xl:gap-3 @4xl:auto-cols-max @4xl:grid-flow-col @4xl:grid-cols-[minmax(0,1fr)_19%_19%]',
                className,
            )}
            onSubmit={(event) => {
                event.preventDefault();
                onSubmit();
            }}
        >
            <div className="relative col-span-2 min-w-0 @2xl:col-span-1">
                {busy ? (
                    <LoaderCircle
                        aria-hidden
                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 animate-spin text-primary motion-reduce:animate-none"
                    />
                ) : (
                    <Search
                        aria-hidden
                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                )}
                <Input
                    type="search"
                    aria-label={label}
                    placeholder={placeholder}
                    maxLength={maxLength}
                    className="h-9 rounded-lg pl-9 shadow-none"
                    value={search}
                    onChange={(event) => onSearch(event.target.value)}
                />
            </div>
            {children}
            <div
                inert={!filtered}
                className={`col-span-full overflow-hidden transition-[max-width,max-height,opacity,margin] duration-250 ease-in-out motion-reduce:transition-none @4xl:col-span-1 ${filtered ? 'max-h-5 opacity-100 @4xl:max-h-10 @4xl:max-w-52' : '-mt-2 max-h-0 opacity-0 @2xl:-mt-3 @4xl:mt-0 @4xl:-ml-3 @4xl:max-h-10 @4xl:max-w-0'}`}
            >
                <div className="flex items-center justify-between gap-3 text-[13px] whitespace-nowrap @4xl:w-52 @4xl:justify-end @4xl:pl-1">
                    <span role="status" className="text-muted-foreground">
                        {total} {total === 1 ? 'match' : 'matches'}
                    </span>
                    <button
                        type="button"
                        onClick={onReset}
                        className="inline-flex cursor-pointer items-center gap-1.5 pl-3 font-medium text-primary hover:underline focus-visible:-outline-offset-2 @4xl:border-l"
                    >
                        <RotateCcw className="size-3.5" /> Reset filters
                    </button>
                </div>
            </div>
        </form>
    );
}
