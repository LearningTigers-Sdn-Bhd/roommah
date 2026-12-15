import type { ReactNode } from 'react';
import InputError from '@/components/app/input-error';
import { Field, FieldLabel } from '@/components/ui/field';

export function DetailField({
    id,
    label,
    error,
    children,
}: {
    id?: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <Field className="min-w-0 gap-2" data-invalid={!!error}>
            {id ? (
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
            ) : (
                <span className="text-sm font-medium">{label}</span>
            )}
            {children}
            <InputError role="alert" message={error} />
        </Field>
    );
}
