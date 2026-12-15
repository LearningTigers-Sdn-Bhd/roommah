import type { ReactNode } from 'react';
import { FieldSet, FieldLegend, FieldDescription } from '@/components/ui/field';
export function FormSection({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <FieldSet className="min-w-0 gap-3">
            <FieldLegend className="text-sm font-semibold">{title}</FieldLegend>
            {description && <FieldDescription>{description}</FieldDescription>}
            {children}
        </FieldSet>
    );
}
