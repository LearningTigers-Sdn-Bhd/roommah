import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Item = Pick<
    ComponentProps<typeof Link>,
    'title' | 'onStart' | 'onBefore' | 'preserveScroll' | 'preserveState'
> & {
    href: NonNullable<ComponentProps<typeof Link>['href']>;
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
    return (
        <nav
            aria-label={label}
            className={cn(
                'flex flex-wrap gap-1 print:hidden',
                segmented
                    ? 'w-fit max-w-full rounded-xl bg-muted p-1'
                    : 'border-b pb-2',
                className,
            )}
        >
            {items.map(
                ({ label, active, icon: Icon, count, attention, ...link }) => (
                    <Link
                        key={
                            typeof link.href === 'string'
                                ? link.href
                                : link.href.url
                        }
                        {...link}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            (Icon || count !== undefined) &&
                                'group inline-flex items-center gap-1.5',
                            segmented
                                ? 'h-9 rounded-lg px-2 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-ring aria-[current=page]:bg-background aria-[current=page]:text-primary aria-[current=page]:shadow-sm aria-[current=page]:ring-1 aria-[current=page]:ring-foreground/5 @2xl:h-8 @2xl:gap-2 @2xl:px-3 @2xl:text-sm'
                                : 'rounded-md px-3 py-2 text-sm font-medium hover:bg-accent focus-visible:ring-2',
                            !segmented && active && 'bg-muted',
                            itemClassName,
                        )}
                    >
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
                                        : 'bg-background/80 text-muted-foreground group-aria-[current=page]:bg-primary group-aria-[current=page]:text-primary-foreground',
                                )}
                            >
                                {count}
                            </span>
                        )}
                    </Link>
                ),
            )}
        </nav>
    );
}
