import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
export function OfficeTabs({
    items,
    label,
}: {
    items: { label: string; href: string; active?: boolean }[];
    label: string;
}) {
    return (
        <nav
            aria-label={label}
            className="flex flex-wrap gap-1 border-b pb-2 print:hidden"
        >
            {items.map((item) => (
                <Link
                    key={item.href}
                    href={item.href}
                    aria-current={item.active ? 'page' : undefined}
                    className={cn(
                        'rounded-md px-3 py-2 text-sm font-medium hover:bg-accent focus-visible:ring-2',
                        item.active && 'bg-muted',
                    )}
                >
                    {item.label}
                </Link>
            ))}
        </nav>
    );
}
