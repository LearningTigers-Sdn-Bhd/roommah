import type { ReactNode } from 'react';
import {
    Empty,
    EmptyTitle,
    EmptyDescription,
    EmptyHeader,
} from '@/components/ui/empty';
export function EmptyState({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children?: ReactNode;
}) {
    return (
        <Empty className="whitespace-normal">
            <EmptyHeader>
                <EmptyTitle>{title}</EmptyTitle>
                {description && (
                    <EmptyDescription>{description}</EmptyDescription>
                )}
            </EmptyHeader>
            {children}
        </Empty>
    );
}
