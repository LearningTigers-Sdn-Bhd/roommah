import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';

/** A titled block of the guest profile, with its icon. */
export function SectionCard({
    title,
    description,
    icon: Icon,
    className,
    divided = false,
    children,
}: {
    title: string;
    description: string;
    icon: LucideIcon;
    /** Lays out the body. */
    className?: string;
    /** Draws a line under the header. */
    divided?: boolean;
    children: ReactNode;
}) {
    return (
        <Card className="min-w-0 gap-4 rounded-2xl py-5 shadow-xs">
            <CardHeader
                className={cn(
                    'flex-row items-center gap-3 px-5',
                    divided && 'border-b pb-4',
                )}
            >
                <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                    <Icon aria-hidden className="size-4.5" />
                </span>
                <div className="min-w-0 space-y-1">
                    <CardTitle>
                        <h2>{title}</h2>
                    </CardTitle>
                    <CardDescription>{description}</CardDescription>
                </div>
            </CardHeader>
            <CardContent className={cn('px-5', className)}>
                {children}
            </CardContent>
        </Card>
    );
}
