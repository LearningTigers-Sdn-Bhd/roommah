import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useRef, useLayoutEffect, type ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Destination = Pick<
    ComponentProps<typeof Link>,
    | 'only'
    | 'title'
    | 'onStart'
    | 'onBefore'
    | 'preserveScroll'
    | 'preserveState'
> & {
    href: NonNullable<ComponentProps<typeof Link>['href']>;
};
type Item = (Destination | { onSelect: () => void }) & {
    label: string;
    active?: boolean;
    icon?: LucideIcon;
    count?: number;
    attention?: boolean;
};

export function OfficeTabs({
    items,
    label,
    variant = 'default',
    className,
    itemClassName,
}: {
    items: Item[];
    label: string;
    variant?: 'default' | 'segmented';
    className?: string;
    itemClassName?: string;
}) {
    const segmented = variant === 'segmented';
    const container = useRef<HTMLElement>(null);
    const pill = useRef<HTMLSpanElement>(null);
    useLayoutEffect(() => {
        const root = container.current;
        const indicator = pill.current;
        if (!segmented || !root || !indicator) return;
        const position = () => {
            const current = root.querySelector<HTMLElement>(
                '[data-selected="true"]',
            );
            indicator.hidden = !current;
            if (!current) return;
            indicator.style.transform = `translate(${current.offsetLeft}px,${current.offsetTop}px)`;
            indicator.style.width = current.offsetWidth + 'px';
            indicator.style.height = current.offsetHeight + 'px';
        };
        position();
        const observer = new ResizeObserver(position);
        observer.observe(root);
        root.querySelectorAll('[data-selected]').forEach((el) =>
            observer.observe(el),
        );
        return () => observer.disconnect();
    }, [segmented, items]);
    const Container = items.some((item) => 'onSelect' in item) ? 'div' : 'nav';
    return (
        <Container
            ref={(node: HTMLElement | null) => {
                container.current = node;
            }}
            role={Container === 'div' ? 'group' : undefined}
            aria-label={label}
            className={cn(
                'flex flex-wrap gap-1 print:hidden',
                segmented
                    ? 'relative isolate w-fit max-w-full rounded-xl bg-muted p-1'
                    : 'border-b pb-2',
                className,
            )}
        >
            {segmented && (
                <span
                    ref={pill}
                    aria-hidden="true"
                    className="pointer-events-none absolute top-0 left-0 -z-10 rounded-lg bg-background shadow-sm ring-1 ring-foreground/5 transition-[transform,width,height] duration-250 ease-in-out motion-reduce:transition-none"
                />
            )}
            {items.map(
                ({
                    label,
                    active,
                    icon: Icon,
                    count,
                    attention,
                    ...destination
                }) => {
                    const classes = cn(
                        (Icon || count !== undefined) &&
                            'group inline-flex items-center gap-1.5',
                        segmented
                            ? 'h-9 cursor-pointer rounded-lg px-2 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-ring data-[selected=true]:text-primary @2xl:h-8 @2xl:gap-2 @2xl:px-3 @2xl:text-sm'
                            : 'rounded-md px-3 py-2 text-sm font-medium hover:bg-accent focus-visible:ring-2',
                        !segmented && active && 'bg-muted',
                        itemClassName,
                    );
                    const content = (
                        <>
                            {Icon && (
                                <Icon
                                    aria-hidden="true"
                                    className="size-3.5 shrink-0 @2xl:size-4"
                                />
                            )}
                            {label}
                            {count !== undefined && (
                                <span
                                    className={cn(
                                        'inline-grid min-w-5 place-items-center rounded-full px-1.5 text-[11px] leading-5 font-semibold tabular-nums',
                                        attention && count > 0
                                            ? 'bg-amber-100 text-amber-900 dark:bg-amber-900 dark:text-amber-100'
                                            : 'bg-background/80 text-muted-foreground group-data-[selected=true]:bg-primary group-data-[selected=true]:text-primary-foreground',
                                    )}
                                >
                                    {count}
                                </span>
                            )}
                        </>
                    );
                    if ('onSelect' in destination)
                        return (
                            <button
                                type="button"
                                key={label}
                                aria-pressed={!!active}
                                data-selected={!!active}
                                onClick={destination.onSelect}
                                className={classes}
                            >
                                {content}
                            </button>
                        );
                    return (
                        <Link
                            key={
                                typeof destination.href === 'string'
                                    ? destination.href
                                    : destination.href.url
                            }
                            {...destination}
                            aria-current={active ? 'page' : undefined}
                            data-selected={!!active}
                            className={classes}
                        >
                            {content}
                        </Link>
                    );
                },
            )}
        </Container>
    );
}
